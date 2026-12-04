<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $request->hasSession()) {
            abort(401, 'Inicia sesión para continuar.');
        }

        if (! $user->active || $request->session()->get('user_version') !== $user->session_version) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(401, 'Tu sesión terminó. Inicia sesión de nuevo.');
        }

        return $next($request);
    }
}
