<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\HomeImage;
use App\Models\User;

/**
 * Las fotos del inicio (gestor de contenidos, 1.24) las maneja el admin.
 */
class HomeImagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function update(User $user, HomeImage $image): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function delete(User $user, HomeImage $image): bool
    {
        return $user->hasRole(Role::Admin);
    }
}
