<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Usuarios en el admin (tarea 1.25): el admin los ve y les da soporte. No
 * puede deshabilitar su propia cuenta ni la de otro admin; el superadmin sí
 * deshabilita a otros admins, menos a otro superadmin.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function view(User $user, User $model): bool
    {
        return $user->hasRole(Role::Admin);
    }

    /**
     * Enlace para cambiar la contraseña, reenviar la verificación y quitar el
     * doble factor.
     */
    public function support(User $user, User $model): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function disable(User $user, User $model): bool
    {
        if (! $user->hasRole(Role::Admin) || $user->is($model)) {
            return false;
        }

        if ($model->hasRole(Role::Admin)) {
            return $user->isSuperAdmin() && ! $model->isSuperAdmin();
        }

        return true;
    }
}
