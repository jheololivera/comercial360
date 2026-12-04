<?php

use App\Enums\UserRole;
use App\Http\Middleware\LeerReportes;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Models\Venta;
use App\Services\GestionCompras;
use App\Services\GestionVentas;
use App\Services\Inventario;
use App\Services\PeriodoReporte;
use App\Services\ReporteCompras;
use App\Services\ReporteExistencias;
use App\Services\ReporteVentas;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$configuration = config('database.connections.pgsql');
if (config('database.default') !== 'pgsql' || $configuration['host'] !== '127.0.0.1'
    || ! in_array((int) $configuration['port'], [55432, 55433], true) || ! preg_match('/^comercial360_test_[a-f0-9]{12}$/D', $configuration['database'])
    || ! empty($configuration['url'])) {
    throw new RuntimeException('Ejecuta postgres_lab.php para crear una base de pruebas independiente antes de las carreras.');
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
        $operation = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        if (is_array($operation)) {
            $actor = $operation['_qa_actor'] ?? (int) $argv[4];
            unset($operation['_qa_actor']);
            $sale = app(GestionVentas::class)->vender($operation, User::findOrFail($actor));
            echo "sale:{$sale->id}\n";
        } else {
            app(GestionCompras::class)->confirmar($operation, (int) $argv[4]);
            echo "confirmed\n";
        }
    } catch (ValidationException $error) {
        echo 'rejected: '.$error->getMessage()."\n";
    }

    exit;
}

function race(string $schema, array $operations, int $user, string $lockedTable, int $lockedId): array
{
    $workers = [];
    DB::beginTransaction();
    try {
        DB::table($lockedTable)->where('id', $lockedId)->lockForUpdate()->first();
        foreach ($operations as $index => $operation) {
            $process = proc_open(
                [PHP_BINARY, __FILE__, '--worker', $schema, json_encode($operation, JSON_THROW_ON_ERROR), (string) $user, (string) $index],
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

    $serial = Producto::create([
        'sku' => 'SERIAL-TEST', 'nombre' => 'Unidad de prueba', 'categoria_id' => $category->id, 'marca_id' => $brand->id,
        'precio_venta' => 25, 'precio_minimo' => 15, 'requiere_serie' => true,
    ]);
    app(Inventario::class)->operacion([[
        'producto_id' => $serial->id, 'cantidad' => 1, 'costo_unitario' => '8', 'series' => ['0001'],
    ]], 'INVENTARIO_INICIAL', 'Prueba', $user->id);
    $payload = [
        'clave' => (string) Str::uuid(), 'lineas' => [['producto_id' => $serial->id, 'cantidad' => 1, 'precio_unitario' => '20', 'series' => ['0001']]],
        'pago' => ['metodo' => 'EFECTIVO', 'recibido' => '30'],
    ];
    $sellerA = User::factory()->create(['role' => UserRole::Seller]);
    $sellerB = User::factory()->create(['role' => UserRole::Seller]);
    $result = race($schema, [
        $payload + ['_qa_actor' => $sellerA->id],
        array_replace($payload, ['clave' => (string) Str::uuid(), '_qa_actor' => $sellerB->id]),
    ], $user->id, 'productos', $serial->id);
    if (count(array_filter($result, fn ($item) => str_starts_with($item, 'sale:'))) !== 1
        || count(array_filter($result, fn ($item) => str_starts_with($item, 'rejected:'))) !== 1
        || $serial->refresh()->stock_actual !== 0 || Venta::count() !== 1
        || DB::table('pagos')->count() !== 1
        || MovimientoInventario::where('tipo', 'SALIDA_VENTA')->count() !== 1
        || DB::table('auditoria')->where('accion', 'VENTA_CONFIRMADA')->count() !== 1) {
        throw new RuntimeException('Dos ventas compitieron por la misma unidad: '.json_encode($result));
    }
    echo "PostgreSQL: dos ventas simultáneas de la misma serie registran una sola salida.\n";

    $payload['clave'] = (string) Str::uuid();
    $payload['lineas'] = [['producto_id' => $product->id, 'cantidad' => 1, 'precio_unitario' => '20']];
    $result = race($schema, [$payload, $payload], $user->id, 'productos', $product->id);
    if (! str_starts_with($result[0], 'sale:') || $result[0] !== $result[1]
        || $product->refresh()->stock_actual !== 9 || Venta::count() !== 2) {
        throw new RuntimeException('El doble envío no devolvió la misma venta: '.json_encode($result));
    }
    echo "PostgreSQL: dos confirmaciones de la misma clave devuelven la misma venta y descuentan stock una vez.\n";

    $periodo = PeriodoReporte::desde([], 'hoy');
    $reportes = app(ReporteVentas::class);
    $respuesta = app(LeerReportes::class)->handle(Request::create('/api/dashboard'), function () use ($reportes, $periodo) {
        if (DB::selectOne('SHOW transaction_isolation')->transaction_isolation !== 'repeatable read'
            || DB::selectOne('SHOW transaction_read_only')->transaction_read_only !== 'on') {
            throw new RuntimeException('Los reportes deben usar una instantánea de solo lectura.');
        }

        return response()->json($reportes->indicadores($periodo));
    });
    $totales = $respuesta->getData();
    if ($totales->ventas !== 2 || (string) $totales->ingresos !== '40.00' || (string) $totales->costo !== '31.000000'
        || (string) $totales->ganancia !== '9.000000' || (string) $totales->margen !== '22.50') {
        throw new RuntimeException('Los totales y costos históricos de PostgreSQL no coinciden: '.json_encode($totales));
    }
    foreach (['periodo', 'vendedor', 'categoria', 'marca', 'producto', 'venta'] as $grupo) {
        $reportes->rentabilidad($periodo, $grupo)->orderByDesc('ganancia')->paginate(20);
    }
    $filtros = ['producto' => 'SERIAL-TEST', 'cliente' => 'consumidor', 'metodo' => 'EFECTIVO', 'categoria_id' => $category->id];
    $historial = $reportes->totalesHistorial($reportes->historial($periodo, $filtros));
    $stock = app(ReporteExistencias::class)->inventario($periodo, ['disponibilidad' => 'rotacion'])->get();
    $compras = app(ReporteCompras::class)->datos(PeriodoReporte::desde(['desde' => '2026-12-03', 'hasta' => '2026-12-03']), 1);
    if ($historial->ventas !== 1 || (string) $reportes->cobros($periodo)['neto'] !== '40.00'
        || $stock->count() !== 2 || $compras['totales']->compras !== 3) {
        throw new RuntimeException('Falló la verificación de filtros, cobros, movimientos o compras en PostgreSQL.');
    }
    echo "PostgreSQL: agregaciones decimales, agrupaciones, filtros, cobros, inventario y compras verificados.\n";
} finally {
    DB::purge('pgsql');
    config(['database.connections.pgsql' => $configuration]);
    DB::statement('DROP SCHEMA "'.$schema.'" CASCADE');
}
