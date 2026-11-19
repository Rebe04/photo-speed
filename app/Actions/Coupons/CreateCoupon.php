<?php

namespace App\Actions\Coupons;

use App\Models\Coupon;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * El superadmin (docs/ESPECIFICACION.md §3.5, tarea 1.27) o el organizador
 * de un evento (1.27b) crea un cupón.
 * Sin código, se genera uno de 8 caracteres fácil de dictar: sin 0/O ni
 * 1/I/L. Queda en el log quién lo creó.
 */
class CreateCoupon
{
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly SendCoupon $sendCoupon) {}

    /**
     * @param  array<string, mixed>  $attributes  de StoreCouponRequest::coupon()
     * @param  array<string, mixed>  $attributes  de StoreCouponRequest::coupon() o StoreEventCouponRequest::coupon()
     * @param  bool  $send  enviarlo de una vez a su correo (código personal, solo el superadmin)
     */
    public function handle(array $attributes, User $admin, bool $send = false): Coupon
    {
        $coupon = Coupon::query()->create([
            ...$attributes,
            'code' => $attributes['code'] ?? $this->generateCode(),
            'created_by' => $admin->id,
        ]);

        Log::notice('Coupon created.', [
            'user_id' => $admin->id,
            'event_id' => $coupon->event_id,
            'coupon' => $coupon->id,
            'code' => $coupon->code,
            'funding' => $coupon->funding->value,
            'value' => $coupon->valueLabel(),
        ]);

        if ($send && $coupon->email !== null) {
            $this->sendCoupon->handle($coupon, $admin);
        }

        return $coupon;
    }

    private function generateCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (Coupon::query()->where('code', $code)->exists());

        return $code;
    }
}
