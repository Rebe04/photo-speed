<?php

namespace App\Models;

use App\Enums\SettlementKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un corte de liquidación (docs/ESPECIFICACION.md §3.4, tarea 1.42): el
 * automático del 15 y del último día del mes, o «Liquidar ahora» de todos
 * los eventos o de uno. Crea de una vez la liquidación de cada persona.
 *
 * Se crean solo con RunSettlement.
 *
 * @property int $id
 * @property SettlementKind $kind
 * @property int|null $event_id solo en el de un evento
 * @property CarbonImmutable $cutoff_at entran los eventos cuya subida cerró hasta aquí
 * @property int|null $created_by vacío en el automático
 * @property int $payouts_count
 * @property int $amount pesos colombianos enteros: la suma de sus liquidaciones
 * @property int $skipped_count personas con saldo que no se liquidaron (sin verificar o sin cuenta de pago)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event|null $event
 * @property-read User|null $creator
 */
class SettlementRun extends Model
{
    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SettlementKind::class,
            'cutoff_at' => 'datetime',
            'payouts_count' => 'integer',
            'amount' => 'integer',
            'skipped_count' => 'integer',
        ];
    }
}
