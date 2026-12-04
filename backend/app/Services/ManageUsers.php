<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageUsers
{
    public function update(User $user, array $attributes): User
    {
        return DB::transaction(function () use ($user, $attributes) {
            // Serializa los cambios de acceso que pueden reducir el total de administradores.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(360, 1)');
            }

            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $wasActiveAdmin = $user->active && $user->role === UserRole::Administrator;
            $credentialsChanged = array_key_exists('password', $attributes);
            $user->fill($attributes);
            $isActiveAdmin = $user->active && $user->role === UserRole::Administrator;

            if ($wasActiveAdmin && ! $isActiveAdmin && ! User::query()
                ->whereKeyNot($user->id)
                ->where('role', UserRole::Administrator->value)
                ->where('active', true)
                ->exists()) {
                throw ValidationException::withMessages([
                    'active' => 'Debe quedar al menos un administrador activo.',
                ]);
            }

            if (($user->isDirty('active') && ! $user->active) || $credentialsChanged) {
                $user->session_version++;
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $user->save();

            return $user;
        });
    }
}
