<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuración global de la plataforma, en una sola fila que crea la
 * migración. La edita el admin (Admin → Comisiones).
 *
 * @property int $id
 * @property int $platform_fee_bps
 * @property int $max_organizer_fee_bps
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['platform_fee_bps', 'max_organizer_fee_bps'])]
class PlatformSetting extends Model
{
    public static function current(): self
    {
        return self::query()->oldest('id')->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform_fee_bps' => 'integer',
            'max_organizer_fee_bps' => 'integer',
        ];
    }
}
