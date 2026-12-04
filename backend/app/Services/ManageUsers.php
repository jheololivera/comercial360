<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageUsers
{
    public function __construct(private Auditoria $auditoria) {}

    public function create(array $attributes, ?int $actor): User
    {
        return DB::transaction(function () use ($attributes, $actor) {
            $user = User::create($attributes);
            $this->auditoria->registrar('usuarios', 'USUARIO_CREADO', 'usuario', $user->id, $actor,
                despues: $user->only(['role', 'active']));

            return $user;
        });
    }

    public function update(User $user, array $attributes, int $actor): User
    {
        return DB::transaction(function () use ($user, $attributes, $actor) {
            // Serializa los cambios de acceso que pueden reducir el total de administradores.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(360, 1)');
            }

            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $antes = $user->only(['role', 'active']);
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

            $rol = $user->isDirty('role');
            $estado = $user->isDirty('active');
            $perfil = $user->isDirty(['name', 'email']);
            if ($rol || $estado || $credentialsChanged || $user->isDirty('email')) {
                $user->session_version++;
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $user->save();
            $despues = $user->only(['role', 'active']);
            if ($perfil || $credentialsChanged) {
                $this->auditoria->registrar('usuarios', 'USUARIO_MODIFICADO', 'usuario', $user->id, $actor,
                    $antes, $despues + ['perfil_modificado' => $perfil, 'credencial_modificada' => $credentialsChanged]);
            }
            if ($rol) {
                $this->auditoria->registrar('usuarios', 'ROL_CAMBIADO', 'usuario', $user->id, $actor, $antes, $despues);
            }
            if ($estado) {
                $this->auditoria->registrar('usuarios', $user->active ? 'USUARIO_ACTIVADO' : 'USUARIO_DESACTIVADO',
                    'usuario', $user->id, $actor, $antes, $despues);
            }

            return $user;
        });
    }
}
