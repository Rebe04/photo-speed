<?php

namespace App\Models;

use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una parte de una venta en el libro contable (docs/ESPECIFICACION.md §3.2
 * y §7, tarea 1.15). Las partes de un ítem suman lo que costó menos su
 * parte de la comisión de la pasarela.
 *
 * Sin beneficiario: la plataforma, o la parte de los fotógrafos de un
 * paquete que todavía no se reparte (§3.3).
 *
 * @property int $id
 * @property int $order_item_id
 * @property BeneficiaryType $beneficiary_type
 * @property int|null $beneficiary_id
 * @property int $amount pesos colombianos enteros; una devolución resta
 * @property LedgerEntryStatus $status
 * @property CarbonImmutable $available_at desde cuándo se puede liquidar (§3.4)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read OrderItem $orderItem
 * @property-read User|null $beneficiary
 */
#[Fillable(['beneficiary_type', 'beneficiary_id', 'amount', 'status', 'available_at'])]
class LedgerEntry extends Model
{
    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'beneficiary_type' => BeneficiaryType::class,
            'amount' => 'integer',
            'status' => LedgerEntryStatus::class,
            'available_at' => 'datetime',
        ];
    }
}
