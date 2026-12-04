<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Venta;

class VentaPolicy
{
    public function manage(User $user): bool
    {
        return $user->active && $user->role === UserRole::Administrator;
    }

    public function view(User $user, Venta $venta): bool
    {
        return $this->manage($user) || ($user->active && $user->id === $venta->usuario_id);
    }
}
