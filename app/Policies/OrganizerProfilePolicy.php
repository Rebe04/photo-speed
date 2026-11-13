<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\User;

class OrganizerProfilePolicy
{
    /**
     * Ver la cola de solicitudes de organizador.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    /**
     * Cualquier usuario puede pedir ser organizador; el organizador aprobado
     * edita aquí su perfil.
     */
    public function edit(User $user): bool
    {
        return true;
    }

    /**
     * Aprobar o rechazar una solicitud pendiente que no sea la propia. El
     * superadmin también revisa la suya (§2.2).
     */
    public function review(User $user, OrganizerProfile $profile): bool
    {
        return $user->hasRole(Role::Admin)
            && ($profile->user_id !== $user->id || $user->isSuperAdmin())
            && $profile->isPending();
    }
}
