<?php

namespace App\Policies;

use App\Models\LinkPageLink;
use App\Models\User;

/**
 * La página de enlaces (Admin → Enlaces, tarea 1.31) la gestiona solo el
 * superadmin: sus enlaces, su configuración y sus estadísticas.
 */
class LinkPageLinkPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, LinkPageLink $link): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, LinkPageLink $link): bool
    {
        return $user->isSuperAdmin();
    }
}
