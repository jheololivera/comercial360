<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function login(Request $request): UserResource
    {
        abort_unless($request->hasSession(), 419, 'Actualiza la página e inténtalo de nuevo.');

        $validated = $request->validate(
            ['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string', 'max:72']],
            ['email.*' => 'Ingresa un correo válido.', 'password.*' => 'Ingresa una contraseña válida.']
        );
        $email = strtolower(trim($validated['email']));
        $key = 'login-failed:'.hash('sha256', $email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            abort(429, 'Demasiados intentos. Espera un minuto antes de volver a intentar.', [
                'Retry-After' => RateLimiter::availableIn($key),
            ]);
        }

        if (strlen($validated['password']) > 72 || ! Auth::guard('web')->attempt([
            'email' => $email,
            'password' => $validated['password'],
            'active' => true,
        ])) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'Correo o contraseña incorrectos.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $user = Auth::guard('web')->user();
        $request->session()->put('user_version', $user->session_version);

        return new UserResource($user);
    }

    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
