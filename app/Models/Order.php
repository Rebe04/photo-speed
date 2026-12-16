<?php

namespace App\Models;

use App\Actions\Payments\PayFreeOrder;
use App\Enums\OrderStatus;
use App\Support\BusinessDays;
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
 * @property int|null $coupon_id el cupón que se usó (§3.5, 1.27)
 * @property int $subtotal pesos colombianos enteros: lo que se cobra, los precios menos el descuento
 * @property int $discount el descuento del cupón sobre el total de los precios
 * @property string|null $gateway
 * @property string|null $gateway_reference
 * @property int|null $gateway_fee
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $withdrawn_at el comprador la deshizo (retracto, 1.19c)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $buyer
 * @property-read Event $event
 * @property-read Coupon|null $coupon
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, Payment> $payments
 * @property-read Collection<int, Entitlement> $entitlements
 * @property-read Payment|null $latestPayment
 * @property-read Collection<int, PhotoDownload> $downloads
 * @property-read Collection<int, PhotoDownloadEvent> $downloadEvents
 */
#[Fillable(['buyer_id', 'buyer_email', 'event_id', 'coupon_id', 'status', 'subtotal', 'discount'])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'discount' => 0,
    ];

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
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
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
     * Las fotos que se descargaron con ella (1.19c).
     *
     * @return HasMany<PhotoDownload, $this>
     */
    public function downloads(): HasMany
    {
        return $this->hasMany(PhotoDownload::class);
    }

    /**
     * Cada descarga de sus fotos, con la hora y el dispositivo.
     *
     * @return HasMany<PhotoDownloadEvent, $this>
     */
    public function downloadEvents(): HasMany
    {
        return $this->hasMany(PhotoDownloadEvent::class);
    }

    /**
     * Sin pagar, vence a las `photospeed.order_expiry_hours` de creada.
     */
    public function expiresAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->created_at)->addHours((int) config('photospeed.order_expiry_hours'));
    }

    /**
     * Se puede empezar a pagar: pendiente, sin vencer y de un evento que no
     * se canceló (1.41). Un pago que ya estaba en la pasarela se entrega
     * igual (ApplyPaymentUpdate): la compra ya se hizo.
     */
    public function canBePaid(): bool
    {
        return $this->status === OrderStatus::Pending
            && $this->expiresAt()->isFuture()
            && ! $this->event->isCancelled();
    }

    /**
     * Hasta cuándo se puede deshacer la orden pagada (retracto, §9): el final
     * del último día hábil del plazo después del pago, en Colombia.
     */
    public function withdrawalEndsAt(): CarbonImmutable
    {
        return BusinessDays::add(CarbonImmutable::parse($this->paid_at ?? now()), (int) config('photospeed.withdrawal_business_days'))->endOfDay();
    }

    /**
     * Se puede deshacer: pagada, en plazo y sin ninguna foto descargada. Lo
     * vuelve a comprobar WithdrawOrder, con la orden bloqueada. La descarga
     * gratis del evento patrocinado no se deshace: nadie pagó (§3.6, 1.28).
     */
    public function canBeWithdrawn(): bool
    {
        return $this->status === OrderStatus::Paid
            && ! $this->isSponsored()
            && $this->withdrawalEndsAt()->isFuture()
            && ! $this->downloads()->exists();
    }

    /**
     * La descarga gratis de un evento patrocinado (§3.6, 1.28).
     */
    public function isSponsored(): bool
    {
        return $this->gateway === PayFreeOrder::SPONSORED_GATEWAY;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal' => 'integer',
            'discount' => 'integer',
            'gateway_fee' => 'integer',
            'paid_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }
}
