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
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['platform_fee_bps', 'max_organizer_fee_bps', 'min_photo_fee', 'min_package_fee', 'balance_hold_days'])]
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform_fee_bps' => 'integer',
            'max_organizer_fee_bps' => 'integer',
            'min_photo_fee' => 'integer',
            'min_package_fee' => 'integer',
            'balance_hold_days' => 'integer',
        ];
    }
}
