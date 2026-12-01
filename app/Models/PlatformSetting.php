<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuración global de la plataforma, en una sola fila que crea la
 * migración. La edita el admin (Admin → Comisiones): comisiones y días de
 * retención.
 *
 * @property int $id
 * @property int $platform_fee_bps
 * @property int $max_organizer_fee_bps
 * @property int $min_photo_fee
 * @property int $min_package_fee
 * @property int $balance_hold_days días antes de que la parte de una venta se pueda liquidar (§3.4)
 * @property int $transfer_fee_bps costo de transferencia de cada liquidación, en puntos básicos del pago (§3.4, 1.39)
 * @property int $transfer_fee_cap el tope de ese costo, en pesos
 * @property int $sponsored_photo_price precio base por foto del evento patrocinado, con la pasarela incluida (§3.6, 1.28b)
 * @property int $sponsored_min_photo_net lo mínimo que se queda la plataforma por foto, después de descuento y pasarela
 * @property int $sponsored_min_photos el mínimo de «Arma tu cupo»
 * @property list<array{photos: int, discount_bps: int}>|null $sponsored_tiers los paquetes predefinidos
 * @property bool $sponsored_accepts_transfers
 * @property string|null $sponsored_transfer_instructions
 * @property int $link_page_event_count cuántos eventos recientes muestra la página de enlaces, de 0 a 3 (1.31)
 * @property string|null $link_page_tagline el texto corto bajo el logo de la página de enlaces
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'platform_fee_bps', 'max_organizer_fee_bps', 'min_photo_fee', 'min_package_fee', 'balance_hold_days',
    'transfer_fee_bps', 'transfer_fee_cap',
    'sponsored_photo_price', 'sponsored_min_photo_net', 'sponsored_min_photos', 'sponsored_tiers',
    'sponsored_accepts_transfers', 'sponsored_transfer_instructions',
    'link_page_event_count', 'link_page_tagline',
])]
class PlatformSetting extends Model
{
    /** El precio mínimo nunca baja de aquí, aunque la comisión mínima sea 0. */
    public const int MIN_PRICE = 1000;

    public static function current(): self
    {
        return self::query()->oldest('id')->firstOrFail();
    }

    /**
     * Precio con el que la comisión de la plataforma alcanza la comisión
     * mínima (§12, decisión 21), redondeado hacia arriba a la centena.
     */
    public static function minimumPrice(int $minimumFee, int $platformFeeBps): int
    {
        if ($minimumFee <= 0 || $platformFeeBps <= 0) {
            return self::MIN_PRICE;
        }

        $price = intdiv($minimumFee * 10000 + $platformFeeBps - 1, $platformFeeBps);

        return max(self::MIN_PRICE, intdiv($price + 99, 100) * 100);
    }

    /**
     * El costo de transferencia de una liquidación (§3.4, 1.39): el
     * porcentaje del pago, redondeado hacia abajo, hasta el tope. Queda para
     * la plataforma, que paga la transferencia y a quien la hace.
     */
    public function transferFee(int $amount): int
    {
        if ($amount <= 0) {
            return 0;
        }

        return min($this->transfer_fee_cap, intdiv($amount * $this->transfer_fee_bps, 10000));
    }

    /**
     * Los paquetes predefinidos del evento patrocinado, del más chico al más
     * grande (1.28b).
     *
     * @return list<array{photos: int, discount_bps: int}>
     */
    public function sponsoredTiers(): array
    {
        $tiers = array_map(fn (array $tier): array => [
            'photos' => (int) $tier['photos'],
            'discount_bps' => (int) $tier['discount_bps'],
        ], $this->sponsored_tiers ?? []);

        usort($tiers, fn (array $a, array $b): int => $a['photos'] <=> $b['photos']);

        return $tiers;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sponsored_photo_price' => 'integer',
            'sponsored_min_photo_net' => 'integer',
            'sponsored_min_photos' => 'integer',
            'sponsored_tiers' => 'array',
            'sponsored_accepts_transfers' => 'boolean',
            'platform_fee_bps' => 'integer',
            'max_organizer_fee_bps' => 'integer',
            'min_photo_fee' => 'integer',
            'min_package_fee' => 'integer',
            'balance_hold_days' => 'integer',
            'transfer_fee_bps' => 'integer',
            'transfer_fee_cap' => 'integer',
        ];
    }
}
