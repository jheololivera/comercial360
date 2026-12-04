<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$backend = dirname(__DIR__, 2);
$root = dirname($backend);
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$conexion = config('database.connections.pgsql');
if ($conexion['host'] !== '127.0.0.1' || ! in_array((int) $conexion['port'], [55432, 55433], true) || ! empty($conexion['url'])) {
    throw new RuntimeException('El laboratorio requiere PostgreSQL en 127.0.0.1:55432 o :55433 sin DB_URL.');
}

function ejecutar(array $command, string $cwd, array $env): void
{
    $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $cwd, $env);
    if (! is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Falló un paso del laboratorio.');
    }
}

$sufijo = bin2hex(random_bytes(6));
$origen = 'comercial360_test_'.$sufijo;
$destino = 'comercial360_restore_'.$sufijo;
$carpeta = $root.'/.local/lab-'.$sufijo;
$copia = $carpeta.'/copia';
if (! mkdir($carpeta.'/logos-ficticios', recursive: true)) {
    throw new RuntimeException('No se pudo preparar la carpeta local de pruebas.');
}
file_put_contents($carpeta.'/logos-ficticios/ejemplo.png', base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aB1sAAAAASUVORK5CYII=', true
));

config(['database.default' => 'pgsql', 'database.connections.pgsql.database' => 'postgres']);
DB::purge('pgsql');
DB::statement('CREATE DATABASE "'.$origen.'"');
echo "Base de pruebas independiente: {$origen}\n";

$env = array_replace(getenv(), [
    'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => $origen, 'DB_URL' => '',
    'PGHOST' => $conexion['host'], 'PGPORT' => (string) $conexion['port'],
    'PGUSER' => $conexion['username'], 'PGPASSWORD' => (string) $conexion['password'], 'PGSSLMODE' => 'prefer',
]);
ejecutar([PHP_BINARY, __DIR__.'/postgres_inventory.php'], $backend, $env);

config(['database.connections.pgsql.database' => $origen]);
DB::purge('pgsql');
if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
DB::table('configuracion_negocio')->insert(['id' => 1, 'datos' => json_encode([
    'nombre' => 'Negocio ficticio de restauración', 'moneda' => 'BOB', 'logo' => 'logos-negocio/ejemplo.png',
], JSON_THROW_ON_ERROR)]);
app(\App\Services\Auditoria::class)->registrar('negocio', 'CONFIGURACION_MODIFICADA', 'negocio', 1, despues: ['moneda' => 'BOB']);

$powershell = getenv('COMERCIAL360_QA_POWERSHELL') ?: 'powershell.exe';
ejecutar([$powershell, '-NoProfile', '-File', $root.'/scripts/Backup-Comercial360.ps1',
    '-Base', $origen, '-Destino', $copia, '-LogosLegados', $carpeta.'/logos-ficticios'], $root, $env);
ejecutar([$powershell, '-NoProfile', '-File', $root.'/scripts/Restore-Comercial360.ps1',
    '-Copia', $copia, '-BaseNueva', $destino, '-DestinoLogos', $carpeta.'/logos-restaurados'], $root, $env);

config(['database.connections.pgsql.database' => $destino]);
DB::purge('pgsql');
$datos = json_decode(DB::table('configuracion_negocio')->value('datos'), true, flags: JSON_THROW_ON_ERROR);
if ($datos['nombre'] !== 'Negocio ficticio de restauración' || $datos['moneda'] !== 'BOB' || DB::table('auditoria')->count() !== 1
    || hash_file('sha256', $carpeta.'/logos-ficticios/ejemplo.png') !== hash_file('sha256', $carpeta.'/logos-restaurados/ejemplo.png')) {
    throw new RuntimeException('Los datos o archivos restaurados no coinciden.');
}
try {
    DB::table('auditoria')->delete();
    throw new RuntimeException('La auditoría restaurada permitió borrar un registro.');
} catch (\Illuminate\Database\QueryException $error) {
    if ((string) $error->getCode() !== 'P0001') {
        throw $error;
    }
}
echo "Restauración independiente verificada: configuración BOB, auditoría inmutable y logo idéntico.\n";
