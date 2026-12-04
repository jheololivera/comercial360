<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Producto;
use App\Models\User;

class ProductoPolicy
{
    public function manage(User $user): bool
    {
        return $user->active && $user->role === UserRole::Administrator;
    }

    public function view(User $user, Producto $producto): bool
    {
        return $this->manage($user) || $producto->activo;
    }
}
