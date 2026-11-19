<?php

namespace App\Actions\Coupons;

use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Models\Coupon;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Admin → Cupones (docs/ESPECIFICACION.md §3.5, tarea 1.27): cada cupón con
 * sus usos (órdenes pagadas, y las pendientes que apartan uno) y su costo,
 * el descuento que se dio en las órdenes pagadas; el total por campaña; y
 * los eventos que se pueden elegir al crear uno.
 */
class GetCoupons
{
    /** Los eventos más recientes que se ofrecen al crear un cupón. */
    public const int EVENT_OPTIONS = 200;

    /**
     * @return array{coupons: array<int, array<string, mixed>>, campaigns: array<int, array{name: string, coupons: int, uses: int, cost: int}>, events: array<int, array{id: int, name: string, date: string}>, minCharge: int}
     */
    public function handle(): array
    {
        $paid = fn (Builder $orders) => $orders->where('status', OrderStatus::Paid);

        /** @var Collection<int, Coupon> $coupons */
        $coupons = Coupon::query()
            ->with('event:id,name,slug')
            ->withCount(['orders as uses' => $paid])
            ->withCount(['orders as reserved' => fn (Builder $orders) => $orders
                ->where('status', OrderStatus::Pending)
                ->where('created_at', '>', now()->subHours((int) config('photospeed.order_expiry_hours')))])
            ->withSum(['orders as cost' => $paid], 'discount')
            ->orderByDesc('id')
            ->get();

        $rows = $coupons->map(fn (Coupon $coupon): array => [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'funding' => $coupon->funding->value,
            'value' => $coupon->valueLabel(),
            'event' => $coupon->event === null ? null : ['name' => $coupon->event->name, 'slug' => $coupon->event->slug],
            'startsAt' => $coupon->starts_at?->toIso8601String(),
            'endsAt' => $coupon->ends_at?->toIso8601String(),
            'maxUses' => $coupon->max_uses,
            'maxUsesPerBuyer' => $coupon->max_uses_per_buyer,
            'email' => $coupon->email,
            'campaign' => $coupon->campaign,
            // El correo del código personal (CouponGift): su mensaje, ya con el descuento, y el último envío.
            'message' => $coupon->renderedMessage(),
            'sentAt' => $coupon->sent_at?->toIso8601String(),
            'uses' => (int) $coupon->getAttribute('uses'),
            'reserved' => (int) $coupon->getAttribute('reserved'),
            'cost' => (int) $coupon->getAttribute('cost'),
            'active' => ! $coupon->isDisabled(),
            'expired' => $coupon->ends_at !== null && ! $coupon->ends_at->isFuture(),
            'createdAt' => $coupon->created_at?->toIso8601String(),
        ]);

        $campaigns = $rows
            ->whereNotNull('campaign')
            ->groupBy('campaign')
            ->map(fn ($group, string $name): array => [
                'name' => $name,
                'coupons' => $group->count(),
                'uses' => (int) $group->sum('uses'),
                'cost' => (int) $group->sum('cost'),
            ])
            ->sortByDesc('cost')
            ->values()
            ->all();

        $events = Event::query()
            ->where('status', '!=', EventStatus::Draft)
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->limit(self::EVENT_OPTIONS)
            ->get(['id', 'name', 'event_date'])
            ->map(fn (Event $event): array => [
                'id' => $event->id,
                'name' => $event->name,
                'date' => $event->event_date->toDateString(),
            ])
            ->values()
            ->all();

        return [
            'coupons' => $rows->values()->all(),
            'campaigns' => $campaigns,
            'events' => $events,
            // Un cupón no deja por pagar menos que esto (Coupon::discountFor).
            'minCharge' => (int) config('photospeed.min_charge'),
        ];
    }
}
