<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Usuarios en el admin (tarea 1.25): el admin los ve y les da soporte. No
 * puede deshabilitar su propia cuenta ni la de otro admin.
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
        return $user->hasRole(Role::Admin) && $user->isNot($model) && ! $model->hasRole(Role::Admin);
    }
}
