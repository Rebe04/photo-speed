<?php

namespace App\Actions\Sponsorship;

use App\Models\Event;
use App\Models\PlatformSetting;
use App\Support\Revenue;
use Illuminate\Validation\ValidationException;

/**
 * El precio de un paquete de fotos que compra el organizador para su evento
 * patrocinado (docs/ESPECIFICACION.md §3.6, tarea 1.28b), con los precios de
 * Admin → Comisiones:
 *
 * - Un paquete predefinido (sus fotos exactas) lleva su descuento sobre el
 *   precio base por foto; «Arma tu cupo», desde el mínimo de fotos, va al
 *   precio base.
 * - El precio incluye la comisión de la pasarela y se redondea hacia arriba
 *   a la centena.
 * - El mínimo de la plataforma se respeta al final: después del descuento y
 *   de la pasarela, la plataforma nunca se queda con menos del mínimo por
 *   foto. Si el descuento lo baja, el precio sube hasta ahí.
 */
class PriceSponsorPackage
{
    /** El tope de fotos de un paquete: más que esto no es un evento. */
    public const int MAX_PHOTOS = 200_000;

    /**
     * @return array{photos: int, discountBps: int, amount: int, floored: bool}
     *
     * @throws ValidationException si las fotos no son un paquete ni llegan al mínimo.
     */
    public function handle(int $photos, ?PlatformSetting $settings = null): array
    {
        $settings ??= PlatformSetting::current();
        $tier = collect($settings->sponsoredTiers())->firstWhere('photos', $photos);

        if ($tier === null && ($photos < $settings->sponsored_min_photos || $photos > self::MAX_PHOTOS)) {
            throw ValidationException::withMessages(['photos' => __('Build your quota from :min photos.', ['min' => number_format($settings->sponsored_min_photos, 0, ',', '.')])]);
        }

        $discountBps = $tier['discount_bps'] ?? 0;
        $price = self::roundUp(intdiv($photos * $settings->sponsored_photo_price * (10_000 - $discountBps) + 9_999, 10_000));
        $floor = self::floor($photos * $settings->sponsored_min_photo_net);

        return [
            'photos' => $photos,
            'discountBps' => $discountBps,
            'amount' => max($price, $floor),
            'floored' => $floor > $price,
        ];
    }

    /**
     * La firma de lo que el organizador vio: si el precio cambia antes de
     * pagar, se lo mostramos otra vez.
     *
     * @param  array{photos: int, discountBps: int, amount: int, floored: bool}  $price
     */
    public static function quote(Event $event, array $price): string
    {
        return hash('sha256', "{$event->id}|{$price['photos']}|{$price['discountBps']}|{$price['amount']}");
    }

    /**
     * El menor precio, a la centena, con el que la plataforma se queda con
     * al menos `$net` después de la comisión de la pasarela.
     */
    private static function floor(int $net): int
    {
        $amount = self::roundUp($net);

        while ($amount - Revenue::gatewayFee($amount) < $net) {
            $amount += self::roundUp($net - ($amount - Revenue::gatewayFee($amount)));
        }

        return $amount;
    }

    private static function roundUp(int $amount): int
    {
        return intdiv($amount + 99, 100) * 100;
    }
}
