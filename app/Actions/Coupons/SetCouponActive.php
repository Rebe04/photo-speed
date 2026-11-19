<?php

namespace App\Actions\Coupons;

use App\Models\Coupon;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Desactivar o volver a activar un cupón (§3.5, 1.27). Es lo único que
 * cambia de un cupón: las órdenes que ya lo usaron conservan su descuento y
 * su reparto. Una orden pendiente con el cupón todavía se puede pagar.
 */
class SetCouponActive
{
    public function handle(Coupon $coupon, bool $active, User $admin): Coupon
    {
        $coupon->forceFill(['disabled_at' => $active ? null : ($coupon->disabled_at ?? now())])->save();

        Log::notice($active ? 'Super admin enabled a coupon.' : 'Super admin disabled a coupon.', [
            'admin_id' => $admin->id,
            'coupon' => $coupon->id,
            'code' => $coupon->code,
        ]);

        return $coupon;
    }
}
