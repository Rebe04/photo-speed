<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Coupon;
use App\Models\User;

/**
 * Los cupones de Admin → Cupones los crea y los administra solo el
 * superadmin (docs/ESPECIFICACION.md §3.5, tarea 1.27): con ellos la
 * plataforma pone dinero. Los del organizador (1.27b) los crea y los
 * desactiva él, en su evento (EventPolicy::manageCoupons); el superadmin
 * también los ve y los puede desactivar.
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
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $coupon->funding->isOrganizers()
            && $user->hasRole(Role::Organizer)
            && $coupon->event?->organizer_id === $user->id;
    }

    /**
     * Enviar el código personal por correo: solo el superadmin (1.27b), que
     * es a quien escriben los inconformes.
     */
    public function send(User $user, Coupon $coupon): bool
    {
        return $user->isSuperAdmin();
    }
}
