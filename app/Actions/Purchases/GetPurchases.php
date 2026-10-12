<?php

namespace App\Actions\Purchases;

use App\Actions\Packages\ResolveEmptyPackage;
use App\Enums\OrderItemType;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\User;
use App\Support\EventCover;
use App\Support\PhotoAccess;
use Illuminate\Support\Collection;

/**
 * «Mis compras» (docs/ESPECIFICACION.md §4.3 y §8, tarea 1.16): los eventos
 * donde la cuenta compró, del más reciente al más antiguo, con cuántas fotos
 * puede descargar en cada uno y si tiene un paquete que espera algo de ella.
 */
class GetPurchases
{
    /**
     * @return array{events: list<array<string, mixed>>}
     */
    public function handle(User $buyer): array
    {
        $entitlements = PhotoAccess::entitlements($buyer)
            ->with(['event.rules', 'event.sport', 'orderItem'])
            ->get();

        return [
            'events' => array_values($entitlements
                ->groupBy('event_id')
                ->map(fn (Collection $rights): array => $this->event($rights->first()->event, $rights))
                ->sortByDesc('date')
                ->all()),
        ];
    }

    /**
     * @param  Collection<int, Entitlement>  $rights
     * @return array<string, mixed>
     */
    private function event(Event $event, Collection $rights): array
    {
        $packages = $rights->where('type', OrderItemType::Package);

        return [
            'slug' => $event->slug,
            'name' => $event->name,
            'sport' => $event->sport->name,
            'date' => $event->event_date->toDateString(),
            'city' => $event->city,
            'cover' => EventCover::picture($event),
            'photoCount' => PhotoAccess::of($rights)->count(),
            'packageCount' => $packages->count(),
            // Un paquete sin fotos que el comprador todavía puede resolver (1.15b).
            'needsAction' => $packages->contains(fn (Entitlement $package): bool => ResolveEmptyPackage::open($package)),
            'url' => route('purchases.show', $event->slug),
        ];
    }
}
