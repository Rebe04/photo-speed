<?php

namespace App\Policies;

use App\Models\Coupon;
use App\Models\User;

/**
 * Los cupones de la fase 1 los crea y los administra solo el superadmin
 * (docs/ESPECIFICACION.md §3.5, tarea 1.27): con ellos la plataforma pone
 * dinero.
 */
class CouponPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Coupon $coupon): bool
    {
        return $user->isSuperAdmin();
    }
}
