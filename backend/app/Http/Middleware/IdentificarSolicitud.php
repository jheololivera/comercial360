<?php

namespace App\Http\Middleware;

use App\Services\Auditoria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class IdentificarSolicitud
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('solicitud_id', (string) Str::uuid());
        $response = $next($request);
        $response->headers->set('X-Request-ID', Auditoria::solicitud());

        return $response;
    }
}
