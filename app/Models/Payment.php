<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\SurplusReason;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un intento de pagar una orden en la pasarela (docs/ESPECIFICACION.md §9,
 * tarea 1.14), o un paquete de fotos de un evento patrocinado (§3.6, 1.28b):
 * es de uno de los dos.
 *
 * @property int $id
 * @property int|null $order_id
 * @property int|null $sponsor_package_id
 * @property string $gateway
 * @property string $reference
 * @property string|null $transaction_id
 * @property PaymentStatus $status
 * @property int $amount pesos colombianos enteros
 * @property int|null $charged_cents lo que la pasarela dice que cobró al aprobarlo (1.18b)
 * @property string|null $charged_currency
 * @property string|null $method
 * @property array<string, mixed>|null $payload
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $checked_at
 * @property SurplusReason|null $surplus_reason aprobado sin pagar su orden (1.18b)
 * @property CarbonImmutable|null $refund_due_at
 * @property CarbonImmutable|null $refunded_at la devolución, hecha a mano
 * @property int|null $refunded_by
 * @property string|null $refund_reference
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order|null $order
 * @property-read SponsorPackage|null $sponsorPackage
 * @property-read User|null $refunder
 */
#[Fillable(['gateway', 'reference', 'transaction_id', 'status', 'amount', 'charged_cents', 'charged_currency', 'method', 'payload', 'expires_at', 'checked_at'])]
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
     * @return BelongsTo<SponsorPackage, $this>
     */
    public function sponsorPackage(): BelongsTo
    {
        return $this->belongsTo(SponsorPackage::class);
    }

    /**
     * Quien pagó: el comprador de la orden o el organizador del evento del
     * paquete (1.28b).
     */
    public function payer(): User
    {
        return $this->order !== null
            ? $this->order->buyer
            : $this->sponsorPackage()->firstOrFail()->event->organizer;
    }

    /**
     * El correo que se le pasa a la pasarela.
     */
    public function payerEmail(): string
    {
        return $this->order !== null ? $this->order->buyer_email : $this->payer()->email;
    }

    /**
     * A dónde vuelve quien paga: su orden o la pestaña «Patrocinio» del evento.
     */
    public function returnUrl(): string
    {
        if ($this->order_id !== null) {
            return route('orders.show', $this->order_id);
        }

        return route('organizer.events.sponsorship.index', $this->sponsorPackage()->firstOrFail()->event_id);
    }

    /**
     * El admin que registró la devolución de un pago sobrante (1.18b).
     *
     * @return BelongsTo<User, $this>
     */
    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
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
     * Se cobró y no pagó su orden: hay que devolverlo y todavía no se hace.
     */
    public function isRefundDue(): bool
    {
        return $this->refund_due_at !== null && $this->refunded_at === null;
    }

    /**
     * Lo que cobró en pesos, si fue en pesos.
     */
    public function chargedPesos(): ?int
    {
        return $this->charged_currency === 'COP' && $this->charged_cents !== null ? intdiv($this->charged_cents, 100) : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'charged_cents' => 'integer',
            'payload' => 'array',
            'expires_at' => 'datetime',
            'checked_at' => 'datetime',
            'surplus_reason' => SurplusReason::class,
            'refund_due_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }
}
