<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un intento de pagar una orden en la pasarela (docs/ESPECIFICACION.md §9,
 * tarea 1.14).
 *
 * @property int $id
 * @property int $order_id
 * @property string $gateway
 * @property string $reference
 * @property string|null $transaction_id
 * @property PaymentStatus $status
 * @property int $amount pesos colombianos enteros
 * @property string|null $method
 * @property array<string, mixed>|null $payload
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $checked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 */
#[Fillable(['gateway', 'reference', 'transaction_id', 'status', 'amount', 'method', 'payload', 'expires_at', 'checked_at'])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * La pasarela ya conoce la transacción y todavía no la resuelve: un PSE o
     * un Nequi que el comprador está aprobando en su banco.
     */
    public function isInProgress(): bool
    {
        return $this->status === PaymentStatus::Pending && $this->transaction_id !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'payload' => 'array',
            'expires_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }
}
