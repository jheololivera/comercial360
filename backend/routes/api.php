<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\CatalogoArchivoController;
use App\Http\Controllers\ClientesController;
use App\Http\Controllers\ComprasController;
use App\Http\Controllers\InventarioArchivoController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\NegocioController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProveedoresController;
use App\Http\Controllers\ReportesController;
use App\Http\Controllers\TaxonomiaController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VentasController;
use App\Http\Middleware\LeerReportes;
use App\Http\Middleware\RequireActiveSession;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/health', fn () => response()->json(['status' => 'ok']))
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class);

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', RequireActiveSession::class])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'show']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/dashboard/operativo', [ReportesController::class, 'operativo'])->middleware(LeerReportes::class);
    Route::can('manage', Venta::class)->group(function () {
        Route::get('/auditoria', [AuditoriaController::class, 'index']);
        Route::get('/auditoria/exportacion', [AuditoriaController::class, 'exportar']);
        Route::get('/dashboard', [ReportesController::class, 'dashboard'])->middleware(LeerReportes::class);
        Route::get('/reportes/{tipo}', [ReportesController::class, 'index'])
            ->whereIn('tipo', ['ventas', 'rentabilidad', 'inventario', 'compras', 'cobros'])->middleware(LeerReportes::class);
        Route::get('/reportes/{tipo}/exportacion/{formato}', [ReportesController::class, 'exportar'])
            ->whereIn('tipo', ['ventas', 'inventario'])->whereIn('formato', ['xlsx', 'csv', 'pdf']);
    });

    Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class);
    Route::post('/users', [UserController::class, 'store'])->can('create', User::class);
    Route::patch('/users/{user}', [UserController::class, 'update'])->can('update', 'user');

    Route::get('/clientes', [ClientesController::class, 'index']);
    Route::post('/clientes', [ClientesController::class, 'store']);
    Route::patch('/clientes/{cliente}', [ClientesController::class, 'update'])->can('manage', Venta::class)->whereNumber('cliente');
    Route::get('/negocio/moneda', [NegocioController::class, 'currency']);
    Route::get('/ventas', [VentasController::class, 'index']);
    Route::post('/ventas', [VentasController::class, 'store']);
    Route::get('/ventas/{venta}', [VentasController::class, 'show'])->whereNumber('venta');
    Route::get('/ventas/{venta}/nota', [VentasController::class, 'note'])->whereNumber('venta');
    Route::can('manage', Venta::class)->group(function () {
        Route::get('/negocio', [NegocioController::class, 'show']);
        Route::post('/negocio', [NegocioController::class, 'update']);
        Route::post('/ventas/{venta}/anular', [VentasController::class, 'cancel'])->whereNumber('venta');
        Route::post('/ventas/{venta}/reembolso', [VentasController::class, 'refund'])->whereNumber('venta');
    });

    Route::get('/compras', [ComprasController::class, 'index']);
    Route::get('/compras/{id}', [ComprasController::class, 'show'])->whereNumber('id');
    Route::post('/compras', [ComprasController::class, 'store']);
    Route::patch('/compras/{id}', [ComprasController::class, 'update'])->whereNumber('id');
    Route::get('/proveedores/opciones', [ProveedoresController::class, 'options']);
    Route::get('/inventario/movimientos', [InventarioController::class, 'movements']);
    Route::get('/inventario/unidades', [InventarioController::class, 'units']);

    Route::can('manage', Producto::class)->group(function () {
        Route::get('/proveedores', [ProveedoresController::class, 'index']);
        Route::post('/proveedores', [ProveedoresController::class, 'store']);
        Route::patch('/proveedores/{proveedor}', [ProveedoresController::class, 'update'])->whereNumber('proveedor');
        Route::delete('/proveedores/{proveedor}', [ProveedoresController::class, 'destroy'])->whereNumber('proveedor');
        Route::post('/compras/{id}/confirmar', [ComprasController::class, 'confirm'])->whereNumber('id');
        Route::post('/compras/{id}/anular', [ComprasController::class, 'cancel'])->whereNumber('id');
        Route::post('/inventario/inicial', [InventarioController::class, 'initial']);
        Route::post('/inventario/ajustes', [InventarioController::class, 'adjustment']);
        Route::get('/inventario/valoracion', [InventarioController::class, 'valuation']);
        Route::get('/inventario/plantilla', [InventarioArchivoController::class, 'template']);
        Route::post('/inventario/vista-previa', [InventarioArchivoController::class, 'preview']);
        Route::post('/inventario/importar', [InventarioArchivoController::class, 'import']);
    });

    Route::prefix('catalogo')->group(function () {
        Route::get('productos', [ProductoController::class, 'index']);
        Route::get('productos/codigo', [ProductoController::class, 'barcode']);
        Route::get('productos/{producto}', [ProductoController::class, 'show'])->whereNumber('producto');
        Route::get('{tipo}', [TaxonomiaController::class, 'index'])->whereIn('tipo', ['categorias', 'marcas']);

        Route::can('manage', Producto::class)->group(function () {
            Route::post('productos', [ProductoController::class, 'store']);
            Route::patch('productos/{producto}', [ProductoController::class, 'update'])->whereNumber('producto');
            Route::post('productos/{producto}/codigos', [ProductoController::class, 'addBarcode'])->whereNumber('producto');
            Route::delete('productos/{producto}/codigos/{codigo}', [ProductoController::class, 'removeBarcode'])->whereNumber(['producto', 'codigo']);
            Route::post('{tipo}', [TaxonomiaController::class, 'store'])->whereIn('tipo', ['categorias', 'marcas']);
            Route::patch('{tipo}/{id}', [TaxonomiaController::class, 'update'])->whereIn('tipo', ['categorias', 'marcas'])->whereNumber('id');
            Route::delete('{tipo}/{id}', [TaxonomiaController::class, 'destroy'])->whereIn('tipo', ['categorias', 'marcas'])->whereNumber('id');

            Route::get('archivos/plantilla/{formato}', [CatalogoArchivoController::class, 'template'])->whereIn('formato', ['xlsx', 'csv']);
            Route::get('archivos/exportacion/{formato}', [CatalogoArchivoController::class, 'export'])->whereIn('formato', ['xlsx', 'csv']);
            Route::post('archivos/vista-previa', [CatalogoArchivoController::class, 'preview']);
            Route::post('archivos/importacion', [CatalogoArchivoController::class, 'import']);
        });
    });
});
