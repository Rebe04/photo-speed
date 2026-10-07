<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Sport;
use App\Models\User;

/**
 * La lista de deportes la administra el admin.
 */
class SportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function update(User $user, Sport $sport): bool
    {
        return $user->hasRole(Role::Admin);
    }
}
