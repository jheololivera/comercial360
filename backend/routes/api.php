<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogoArchivoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\TaxonomiaController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\RequireActiveSession;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/health', fn () => response()->json(['status' => 'ok']))
    ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class);

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', RequireActiveSession::class])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'show']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/users', [UserController::class, 'index'])->can('viewAny', User::class);
    Route::post('/users', [UserController::class, 'store'])->can('create', User::class);
    Route::patch('/users/{user}', [UserController::class, 'update'])->can('update', 'user');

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
