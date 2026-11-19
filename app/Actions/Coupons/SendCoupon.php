<?php

namespace App\Actions\Coupons;

use App\Models\Coupon;
use App\Models\User;
use App\Notifications\CouponGift;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Envía un código personal a su correo (§3.5, tarea 1.27), con su mensaje
 * y sus instrucciones (CouponGift). Al crearlo o después («Reenviar»), por
 * si el correo rebotó. Queda la fecha del último envío y, en el log, quién
 * lo envió.
 */
class SendCoupon
{
    /**
     * @throws ValidationException si el cupón no es personal
     */
    public function handle(Coupon $coupon, User $admin): void
    {
        if ($coupon->email === null) {
            throw ValidationException::withMessages(['coupon' => __('Only a personal coupon, with an email, can be sent.')]);
        }

        // No se envían instrucciones de un código que ya no sirve.
        if ($coupon->isDisabled() || ($coupon->ends_at !== null && ! $coupon->ends_at->isFuture())) {
            throw ValidationException::withMessages(['coupon' => __('That coupon is disabled or expired: it cannot be sent.')]);
        }

        Notification::route('mail', $coupon->email)->notify(new CouponGift($coupon));

        $coupon->forceFill(['sent_at' => now()])->save();

        Log::notice('Super admin sent a coupon by email.', [
            'admin_id' => $admin->id,
            'coupon' => $coupon->id,
            'code' => $coupon->code,
        ]);
    }
}
