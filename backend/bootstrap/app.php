<?php

use App\Http\Middleware\IdentificarSolicitud;
use App\Http\Middleware\VerificarProxy;
use App\Services\Auditoria;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->append(VerificarProxy::class);
        $middleware->prependToGroup('api', IdentificarSolicitud::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (QueryException $error) {
            if (app()->isProduction()) {
                Log::error('Error de base de datos.', ['codigo' => $error->getCode(), 'solicitud' => Auditoria::solicitud()]);

                return false;
            }
        });
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function ($response) {
            if (request()->is('api/*')) {
                if ($response->getStatusCode() === 500) {
                    $response = response()->json(['message' => 'No se pudo completar la operación.'], 500);
                }
                $response->headers->set('X-Request-ID', Auditoria::solicitud());
            }

            return $response;
        });
    })->create();
