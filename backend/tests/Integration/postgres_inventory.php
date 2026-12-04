<?php

use App\Enums\UserRole;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\GestionCompras;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$configuration = config('database.connections.pgsql');
if (config('database.default') !== 'pgsql' || $configuration['host'] !== '127.0.0.1'
    || (int) $configuration['port'] !== 55432 || $configuration['database'] !== 'comercial360'
    || ! empty($configuration['url'])) {
    throw new RuntimeException('La prueba requiere el PostgreSQL aislado comercial360 en 127.0.0.1:55432.');
}

function connectSchema(string $schema): void
{
    if (! preg_match('/^inv_test_[0-9a-f]{12}$/D', $schema)) {
        throw new RuntimeException('Esquema de pruebas inválido.');
    }

    config(['database.connections.pgsql.search_path' => $schema]);
    DB::purge('pgsql');
}

if (($argv[1] ?? null) === '--worker') {
    connectSchema($argv[2]);
    DB::select("SELECT set_config('application_name', ?, false)", [$argv[2].'_'.$argv[5]]);
    DB::statement("SET lock_timeout TO '12s'");
    try {
        app(GestionCompras::class)->confirmar((int) $argv[3], (int) $argv[4]);
        echo "confirmed\n";
    } catch (ValidationException $error) {
        echo 'rejected: '.$error->getMessage()."\n";
    }

    exit;
}

function race(string $schema, array $purchases, int $user, string $lockedTable, int $lockedId): array
{
    $workers = [];
    DB::beginTransaction();
    try {
        DB::table($lockedTable)->where('id', $lockedId)->lockForUpdate()->first();
        foreach ($purchases as $index => $id) {
            $process = proc_open(
                [PHP_BINARY, __FILE__, '--worker', $schema, (string) $id, (string) $user, (string) $index],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            if (! is_resource($process)) {
                throw new RuntimeException('No se pudo iniciar el proceso concurrente.');
            }
            $workers[] = [$process, $pipes];
        }

        $blocked = 0;
        for ($attempt = 0; $attempt < 80 && $blocked < 2; $attempt++) {
            DB::select('SELECT pg_stat_clear_snapshot()');
            $blocked = (int) DB::selectOne(
                "SELECT count(*) AS total FROM pg_stat_activity WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'",
                [$schema.'_0', $schema.'_1']
            )->total;
            if ($blocked < 2) {
                usleep(75000);
            }
        }
        if ($blocked !== 2) {
            throw new RuntimeException('No se observaron ambos procesos esperando un bloqueo PostgreSQL.');
        }
    } finally {
        DB::rollBack();
        foreach ($workers as [$process, $pipes]) {
            $output[] = trim(stream_get_contents($pipes[1]));
            $errors = trim(stream_get_contents($pipes[2]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0 || $errors !== '') {
                throw new RuntimeException('Falló un proceso concurrente: '.$errors);
            }
        }
    }

    return $output;
}

$schema = 'inv_test_'.bin2hex(random_bytes(6));
DB::statement('CREATE SCHEMA "'.$schema.'"');
try {
    connectSchema($schema);
    if (Artisan::call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException(Artisan::output());
    }
    $user = User::factory()->create(['role' => UserRole::Administrator]);
    $category = Categoria::create(['nombre' => 'Prueba', 'nombre_normalizado' => 'prueba', 'activo' => true]);
    $brand = Marca::create(['nombre' => 'Prueba', 'nombre_normalizado' => 'prueba', 'activo' => true]);
    $product = Producto::create([
        'sku' => 'TEST', 'nombre' => 'Prueba', 'categoria_id' => $category->id, 'marca_id' => $brand->id,
        'precio_venta' => 25, 'precio_minimo' => 15,
    ]);
    $purchases = app(GestionCompras::class);
    $draft = function (int $quantity, string $cost) use ($purchases, $user, $product): int {
        $supplier = Proveedor::create(['nombre' => 'Proveedor concurrente', 'activo' => true]);

        return $purchases->guardar([
            'proveedor_id' => $supplier->id, 'fecha' => '2026-12-03',
            'lineas' => [['producto_id' => $product->id, 'cantidad' => $quantity, 'costo_unitario' => $cost]],
        ], $user->id, null, true)->id;
    };

    $first = $draft(2, '10');
    $result = race($schema, [$first, $first], $user->id, 'compras', $first);
    if (count(array_filter($result, fn ($item) => $item === 'confirmed')) !== 1
        || count(array_filter($result, fn ($item) => str_starts_with($item, 'rejected:'))) !== 1
        || $product->refresh()->stock_actual !== 2 || MovimientoInventario::count() !== 1) {
        throw new RuntimeException('La confirmación duplicada no se rechazó correctamente: '.json_encode($result));
    }
    echo "PostgreSQL: dos confirmaciones simultáneas de una compra registran una sola entrada.\n";

    $result = race($schema, [$draft(3, '20'), $draft(5, '30')], $user->id, 'productos', $product->id);
    if ($result !== ['confirmed', 'confirmed'] || $product->refresh()->stock_actual !== 10
        || $product->costo_promedio !== '23.000000' || MovimientoInventario::count() !== 3) {
        throw new RuntimeException('Las entradas concurrentes no conservaron stock y costo: '.json_encode($result));
    }
    echo "PostgreSQL: dos compras simultáneas preservan stock 10 y costo promedio 23.000000.\n";

    try {
        DB::table('movimientos_inventario')->where('id', MovimientoInventario::min('id'))->update(['motivo' => 'Alteración']);
        throw new RuntimeException('Un movimiento confirmado pudo modificarse.');
    } catch (QueryException $error) {
        if ((string) $error->getCode() !== 'P0001') {
            throw $error;
        }
    }
    echo "PostgreSQL: el disparador rechazó la modificación de un movimiento confirmado.\n";
} finally {
    DB::purge('pgsql');
    config(['database.connections.pgsql' => $configuration]);
    DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
}
