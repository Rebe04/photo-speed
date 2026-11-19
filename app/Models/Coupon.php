<?php

namespace App\Models;

use App\Enums\CouponDiscountType;
use App\Enums\CouponFunding;
use App\Enums\OrderStatus;
use App\Support\Revenue;
use Carbon\CarbonImmutable;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un cupón de descuento (docs/ESPECIFICACION.md §3.5, tarea 1.27): un código
 * que el comprador escribe al pagar y que baja el total de su orden. Los de
 * la plataforma y el compartido especial los crea el superadmin (1.27); los
 * del organizador y el compartido del evento, el organizador para su evento
 * (1.27b). Quedan fijos al crearlos: solo se
 * desactivan y se vuelven a activar, para que las órdenes que ya los usaron
 * conserven su reparto.
 *
 * @property int $id
 * @property string $code en mayúsculas, sin espacios
 * @property CouponFunding $funding quién pone el descuento
 * @property CouponDiscountType $discount_type
 * @property int|null $percent_bps porcentaje, en puntos básicos
 * @property int|null $amount monto fijo, en pesos enteros
 * @property int|null $event_id null = todos los eventos
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int|null $max_uses órdenes pagadas en total; null = sin límite
 * @property int $max_uses_per_buyer
 * @property string|null $email código personal: solo para la compra de ese correo
 * @property string|null $campaign
 * @property string|null $message el mensaje del correo del código personal, con `{descuento}`
 * @property CarbonImmutable|null $sent_at la última vez que se le envió por correo
 * @property int $created_by
 * @property CarbonImmutable|null $disabled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event|null $event
 * @property-read User $creator
 */
#[Fillable(['code', 'funding', 'discount_type', 'percent_bps', 'amount', 'event_id', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_buyer', 'email', 'campaign', 'message', 'created_by'])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    /** El compartido llega hasta el 99 % (§3.5). */
    public const int MAX_SHARED_BPS = 9_900;

    /** En el mensaje del correo, se cambia por el valor del descuento. */
    public const string DISCOUNT_MARKER = '{descuento}';

    /** Largo máximo del mensaje del correo. */
    public const int MAX_MESSAGE = 1_000;

    /**
     * Como lo guarda la tabla: en mayúsculas y sin espacios, para que
     * «verano 5» y «VERANO5» sean el mismo código.
     */
    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $code));
    }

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
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Las órdenes que gastan un uso: las pagadas y las pendientes sin vencer,
     * que lo apartan para que no se cuelen más usos de los que hay (§3.5).
     *
     * @return HasMany<Order, $this>
     */
    public function takenOrders(): HasMany
    {
        return $this->orders()->where(fn (Builder $orders) => $orders
            ->where('status', OrderStatus::Paid)
            ->orWhere(fn (Builder $pending) => $pending
                ->where('status', OrderStatus::Pending)
                ->where('created_at', '>', now()->subHours((int) config('photospeed.order_expiry_hours')))));
    }

    /**
     * El descuento de un carrito de ese evento (§3.5): el de discountFor, con
     * el tope por orden de los cupones del organizador (capFor).
     *
     * @param  array<int, int>  $prices  el precio de cada ítem
     */
    public function discountForCart(array $prices, Event $event): int
    {
        return $this->discountFor(array_sum($prices), $this->capFor($prices, $event));
    }

    /**
     * El tope por orden de los cupones del organizador (1.27b), o null si
     * no tiene. Con los precios completos y las comisiones del evento:
     *
     * - Del organizador: lo que él gana en esa orden a precio completo, así
     *   su parte nunca queda en negativo aunque cambie su comisión.
     * - Compartido del evento: el menor máximo que aceptaron los fotógrafos
     *   (Event::sharedDiscountCapBps), y nunca más de lo que ganan el
     *   organizador y los fotógrafos juntos: la parte de la plataforma no
     *   se toca.
     *
     * @param  array<int, int>  $prices  el precio de cada ítem
     */
    public function capFor(array $prices, Event $event): ?int
    {
        if (! $this->funding->isOrganizers()) {
            return null;
        }

        $event->loadMissing('rules');
        $splits = Revenue::fullPriceSplits($prices, $event->platformFeeBps(), $event->rules->organizer_fee_bps ?? 0);
        $organizer = array_sum(array_column($splits, 'organizer'));

        if ($this->funding === CouponFunding::Organizer) {
            return $organizer;
        }

        return min(
            intdiv(array_sum($prices) * $event->sharedDiscountCapBps(), 10_000),
            $organizer + array_sum(array_column($splits, 'photographers')),
        );
    }

    /**
     * El descuento sobre ese total, en pesos enteros: nunca lo deja por
     * debajo de $0, y solo el de la plataforma pasa del 99 % (§3.5). El
     * porcentaje se redondea hacia abajo. `$cap` es el tope por orden de
     * los del organizador (capFor).
     *
     * Tampoco deja por pagar entre $1 y `photospeed.min_charge`: con el de
     * la plataforma la orden queda gratis, y con los demás se paga ese
     * mínimo (o el total, si es menos).
     */
    public function discountFor(int $total, ?int $cap = null): int
    {
        $discount = $this->discount_type === CouponDiscountType::Percent
            ? intdiv($total * (int) $this->percent_bps, 10_000)
            : (int) $this->amount;

        $max = $this->funding === CouponFunding::Platform ? $total : intdiv($total * self::MAX_SHARED_BPS, 10_000);
        $discount = max(0, min($discount, $max, $cap ?? $max));
        $minCharge = (int) config('photospeed.min_charge');
        $charged = $total - $discount;

        if ($charged > 0 && $charged < $minCharge) {
            return $this->funding === CouponFunding::Platform ? $total : max(0, $total - $minCharge);
        }

        return $discount;
    }

    public function isPersonal(): bool
    {
        return $this->email !== null;
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * «5 %», «$10.000» o «Gratis», para el admin.
     */
    public function valueLabel(): string
    {
        return $this->discount_type === CouponDiscountType::Percent && $this->percent_bps === 10_000
            ? 'Gratis'
            : $this->discountLabel();
    }

    /**
     * «5 %», «12,5 %», «100 %» o «$10.000»: lo que va en lugar del marcador
     * del mensaje («te regalamos 10 % de descuento»).
     */
    public function discountLabel(): string
    {
        if ($this->discount_type === CouponDiscountType::Fixed) {
            return '$'.number_format((int) $this->amount, 0, ',', '.');
        }

        return rtrim(rtrim(number_format((int) $this->percent_bps / 100, 2, ',', '.'), '0'), ',').' %';
    }

    /**
     * El mensaje del correo, con el marcador cambiado por el descuento.
     */
    public function renderedMessage(): ?string
    {
        $message = trim((string) $this->message);

        return $message === '' ? null : str_replace(self::DISCOUNT_MARKER, $this->discountLabel(), $message);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'funding' => CouponFunding::class,
            'discount_type' => CouponDiscountType::class,
            'percent_bps' => 'integer',
            'amount' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'max_uses_per_buyer' => 'integer',
            'disabled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
