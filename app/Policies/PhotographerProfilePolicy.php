<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\PhotographerProfile;
use App\Models\User;

class PhotographerProfilePolicy
{
    /**
     * Ver la cola de fotógrafos por verificar.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    /**
     * Crear o editar el perfil propio.
     */
    public function edit(User $user): bool
    {
        return $user->hasRole(Role::Photographer);
    }

    /**
     * Nadie verifica su propio perfil, ni siquiera un admin.
     */
    public function verify(User $user, PhotographerProfile $profile): bool
    {
        return $user->hasRole(Role::Admin)
            && $profile->user_id !== $user->id
            && ! $profile->isVerified();
    }
}
