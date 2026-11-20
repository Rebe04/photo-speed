<?php

namespace App\Actions\Sponsorship;

use App\Enums\EventStatus;
use App\Enums\ManualPaymentMethod;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\PhotoDownload;
use App\Models\SponsorPackage;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/admin/sponsored.tsx (docs/ESPECIFICACION.md
 * §3.6, tarea 1.28): los eventos patrocinados con su cupo, sus paquetes y
 * sus descargas, y la búsqueda de un evento para activarle el modo.
 */
class GetSponsoredEvents
{
    /**
     * @return array<string, mixed>
     */
    public function handle(string $search): array
    {
        $events = Event::query()
            ->where('sponsored', true)
            ->with(['organizer:id,name', 'sponsorPackages' => fn ($packages) => $packages->latest('id')])
            ->withCount(['orders as free_orders_count' => fn (Builder $orders) => $orders->where('status', OrderStatus::Paid)])
            ->latest('event_date')
            ->get();

        return [
            'events' => $events->map(fn (Event $event): array => [
                ...$this->summary($event),
                'quota' => $event->sponsoredPhotosQuota(),
                'used' => $event->sponsoredPhotosUsed(),
                'orders' => (int) $event->getAttribute('free_orders_count'),
                'downloads' => PhotoDownload::query()->whereHas('photo', fn (Builder $photos) => $photos->where('event_id', $event->id))->count(),
                'packages' => $event->sponsorPackages->map(fn (SponsorPackage $package): array => [
                    'id' => $package->id,
                    'photos' => $package->photos,
                    'amount' => $package->amount,
                    'method' => $package->method->label(),
                    'reference' => $package->reference,
                    'createdAt' => $package->created_at?->toIso8601String(),
                ])->all(),
            ])->all(),
            'search' => $search,
            'results' => $search === '' ? [] : $this->search($search),
            'methods' => array_map(fn (ManualPaymentMethod $method): array => [
                'value' => $method->value,
                'label' => $method->label(),
            ], ManualPaymentMethod::cases()),
        ];
    }

    /**
     * Los eventos todavía no patrocinados con ese nombre, para activarles el
     * modo: en borrador o publicados (después de publicado, solo si el modo
     * aún puede cambiar).
     *
     * @return array<int, array<string, mixed>>
     */
    private function search(string $search): array
    {
        $like = '%'.addcslashes(mb_strtolower($search), '\%_').'%';

        return Event::query()
            ->where('sponsored', false)
            ->whereIn('status', [EventStatus::Draft, EventStatus::Published])
            ->whereRaw('lower(name) like ?', [$like])
            ->with('organizer:id,name')
            ->latest('event_date')
            ->limit(10)
            ->get()
            ->map(fn (Event $event): array => $this->summary($event))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Event $event): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'slug' => $event->slug,
            'status' => $event->status->value,
            'eventDate' => $event->event_date->toDateString(),
            'organizer' => $event->organizer->name,
            // Por qué ya no puede cambiar el modo; null: puede.
            'lockedReason' => $event->sponsoredLockedReason(),
        ];
    }
}
