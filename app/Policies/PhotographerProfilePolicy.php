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
     * Pedir el rol de fotógrafo desde la cuenta (1.3b): quien todavía no lo tiene.
     */
    public function become(User $user): bool
    {
        return ! $user->hasRole(Role::Photographer);
    }

    /**
     * Verificar o rechazar una postulación enviada a revisión. Nadie revisa
     * la suya, ni siquiera un admin; solo el superadmin (§2.2).
     */
    public function verify(User $user, PhotographerProfile $profile): bool
    {
        return $user->hasRole(Role::Admin)
            && ($profile->user_id !== $user->id || $user->isSuperAdmin())
            && $profile->isSubmitted();
    }
}
