<?php

namespace App\Models;

use App\Enums\BeneficiaryType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una línea del resumen de una liquidación (docs/ESPECIFICACION.md §3.4,
 * tarea 1.42): lo que paga de un evento en un rol, con las fotos y los
 * paquetes vendidos. Se guarda al crearla, para que el resumen no cambie.
 *
 * @property int $id
 * @property int $payout_id
 * @property int $event_id
 * @property BeneficiaryType $beneficiary_type
 * @property int $photos fotos sueltas vendidas
 * @property int $packages paquetes vendidos
 * @property int $amount pesos colombianos enteros
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Payout $payout
 * @property-read Event $event
 */
class PayoutLine extends Model
{
    /**
     * @return BelongsTo<Payout, $this>
     */
    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'beneficiary_type' => BeneficiaryType::class,
            'photos' => 'integer',
            'packages' => 'integer',
            'amount' => 'integer',
        ];
    }
}
