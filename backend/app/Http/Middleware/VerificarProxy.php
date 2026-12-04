<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarProxy
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction() || ! $request->is('api/*', 'sanctum/*') || $request->is('api/health')) {
            return $next($request);
        }

        $clave = config('ingress.proxy_key');
        abort_unless(is_string($clave) && strlen($clave) >= 32
            && hash_equals($clave, (string) $request->header('X-Comercial360-Proxy')), 403);

        $ip = $request->header('X-Comercial360-Client');
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            $request->server->set('REMOTE_ADDR', $ip);
        }

        $request->headers->remove('X-Comercial360-Proxy');
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
