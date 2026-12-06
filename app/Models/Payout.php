<?php

namespace App\Models;

use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una liquidación (docs/ESPECIFICACION.md §3.4 y §7, tarea 1.18): lo que el
 * admin le transfiere a mano a un fotógrafo u organizador. Paga las partes
 * del libro que reservó al prepararse; su monto es la suma de ellas.
 *
 * `destination` es la copia cifrada de la cuenta de pago al preparar la
 * liquidación (los `details` de PayoutAccount), para saber a dónde se pagó
 * aunque el usuario la cambie después.
 *
 * Se crean y cambian solo con las acciones de app/Actions/Payouts.
 *
 * Desde la 1.42 las crea un corte de liquidación (RunSettlement), con su
 * resumen por evento (`lines`); las de antes no tienen corte.
 *
 * @property int $id
 * @property int $beneficiary_id
 * @property int|null $settlement_run_id el corte que la creó
 * @property int $amount pesos colombianos enteros: la suma de sus partes del libro
 * @property int $transfer_fee el costo de transferencia que se descontó (§3.4, 1.39), fijo al prepararla
 * @property PayoutMethod $method
 * @property array<string, string> $destination
 * @property string|null $reference de la transferencia o del envío
 * @property PayoutStatus $status
 * @property CarbonImmutable|null $paid_at
 * @property int|null $created_by vacía en las del corte automático
 * @property int|null $paid_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $beneficiary
 * @property-read User|null $creator
 * @property-read SettlementRun|null $settlementRun
 * @property-read User|null $payer
 */
#[Hidden(['destination'])]
class Payout extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * @return BelongsTo<SettlementRun, $this>
     */
    public function settlementRun(): BelongsTo
    {
        return $this->belongsTo(SettlementRun::class);
    }

    /**
     * El resumen por evento y rol, guardado al crearla (1.42).
     *
     * @return HasMany<PayoutLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayoutLine::class);
    }

    /**
     * Lo que se le transfiere: sus partes menos el costo de transferencia.
     */
    public function transferAmount(): int
    {
        return $this->amount - $this->transfer_fee;
    }

    /**
     * A dónde se transfiere, completo, para el admin.
     *
     * @return array{method: string, bank: string|null, accountType: string|null, number: string, holderName: string, holderDocument: string}
     */
    public function destinationDetails(): array
    {
        return PayoutAccount::destination($this->method, $this->destination);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'transfer_fee' => 'integer',
            'method' => PayoutMethod::class,
            'destination' => 'encrypted:array',
            'status' => PayoutStatus::class,
            'paid_at' => 'datetime',
        ];
    }
}
