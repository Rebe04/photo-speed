<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Una orden de compra, de un solo evento (docs/ESPECIFICACION.md §7). Los
 * precios de sus ítems los calcula el servidor al crearla (1.13).
 *
 * @property int $id
 * @property int $buyer_id
 * @property string $buyer_email respaldo: el correo con el que se compró
 * @property int $event_id
 * @property OrderStatus $status
 * @property int $subtotal pesos colombianos enteros
 * @property string|null $gateway
 * @property string|null $gateway_reference
 * @property int|null $gateway_fee
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $buyer
 * @property-read Event $event
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, Entitlement> $entitlements
 * @property-read Payment|null $latestPayment
 */
#[Fillable(['buyer_id', 'buyer_email', 'event_id', 'status', 'subtotal'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Los derechos de descarga de sus ítems, cuando se pagó (1.15).
     *
     * @return HasManyThrough<Entitlement, OrderItem, $this>
     */
    public function entitlements(): HasManyThrough
    {
        return $this->hasManyThrough(Entitlement::class, OrderItem::class);
    }

    /**
     * Los intentos de pagarla (1.14).
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * Sin pagar, vence a las `photospeed.order_expiry_hours` de creada.
     */
    public function expiresAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->created_at)->addHours((int) config('photospeed.order_expiry_hours'));
    }

    /**
     * Se puede empezar a pagar: pendiente y sin vencer.
     */
    public function canBePaid(): bool
    {
        return $this->status === OrderStatus::Pending && $this->expiresAt()->isFuture();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal' => 'integer',
            'gateway_fee' => 'integer',
            'paid_at' => 'datetime',
        ];
    }
}
