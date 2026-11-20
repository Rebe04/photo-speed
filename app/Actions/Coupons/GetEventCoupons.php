<?php

namespace App\Actions\Coupons;

use App\Enums\CouponFunding;
use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/organizer/events/coupons.tsx (docs/ESPECIFICACION.md
 * §3.5, tarea 1.27b): los cupones del organizador en su evento, con sus usos
 * y lo que le costaron (lo que puso del descuento en las órdenes pagadas),
 * y los topes para crear uno nuevo.
 */
class GetEventCoupons
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event): array
    {
        $event->loadMissing('rules');
        $paid = fn (Builder $orders) => $orders->where('status', OrderStatus::Paid);

        $coupons = Coupon::query()
            ->where('event_id', $event->id)
            ->whereIn('funding', CouponFunding::organizer())
            ->withCount(['orders as uses' => $paid])
            ->withCount(['orders as reserved' => fn (Builder $orders) => $orders
                ->where('status', OrderStatus::Pending)
                ->where('created_at', '>', now()->subHours((int) config('photospeed.order_expiry_hours')))])
            ->withSum(['orders as discount' => $paid], 'discount')
            ->orderByDesc('id')
            ->get();

        $costs = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', OrderStatus::Paid)
            ->whereIn('orders.coupon_id', $coupons->modelKeys())
            ->groupBy('orders.coupon_id')
            ->selectRaw('orders.coupon_id, sum(order_items.organizer_cost) as cost')
            ->pluck('cost', 'coupon_id');

        $maxShared = $event->rules?->max_shared_discount_bps;

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'usesBibs' => $event->uses_bibs,
                // Patrocinado: sin cupones (§3.6, 1.28).
                'sponsored' => $event->sponsored,
            ],
            'coupons' => $coupons->map(fn (Coupon $coupon): array => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'funding' => $coupon->funding->value,
                'value' => $coupon->discountLabel(),
                'startsAt' => $coupon->starts_at?->toIso8601String(),
                'endsAt' => $coupon->ends_at?->toIso8601String(),
                'maxUses' => $coupon->max_uses,
                'maxUsesPerBuyer' => $coupon->max_uses_per_buyer,
                'email' => $coupon->email,
                'campaign' => $coupon->campaign,
                'uses' => (int) $coupon->getAttribute('uses'),
                'reserved' => (int) $coupon->getAttribute('reserved'),
                // El descuento que se dio en las órdenes pagadas, y lo que
                // puso él de eso (con el compartido, los fotógrafos ponen el resto).
                'discount' => (int) $coupon->getAttribute('discount'),
                'cost' => (int) ($costs[$coupon->id] ?? 0),
                'active' => ! $coupon->isDisabled(),
                'expired' => $coupon->ends_at !== null && ! $coupon->ends_at->isFuture(),
            ])->values()->all(),
            'limits' => [
                'organizerFeeBps' => $event->rules->organizer_fee_bps ?? 0,
                // El máximo de la regla y el que rige: el menor que aceptaron los fotógrafos con fotos.
                'maxSharedBps' => $maxShared,
                'sharedCapBps' => $event->sharedDiscountCapBps(),
                'pendingPhotographers' => $maxShared === null ? 0 : $event->enrollments()
                    ->where('photos_count', '>', 0)
                    ->where(fn (Builder $query) => $query
                        ->whereNull('shared_discount_bps')
                        ->orWhere('shared_discount_bps', '<', $maxShared))
                    ->count(),
                'minCharge' => (int) config('photospeed.min_charge'),
            ],
        ];
    }
}
