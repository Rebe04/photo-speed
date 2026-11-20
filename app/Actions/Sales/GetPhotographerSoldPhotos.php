<?php

namespace App\Actions\Sales;

use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoSales;
use App\Support\PhotoThumb;
use App\Support\PublicPhoto;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * Galería de las fotos vendidas del fotógrafo
 * (resources/js/pages/photographer/sales/photos.tsx, tarea 1.17): todas las
 * que vendió, sueltas o en un paquete, con cuántas veces se vendió cada una,
 * la última vendida primero. Se puede ver por evento.
 */
class GetPhotographerSoldPhotos
{
    public const int PER_PAGE = 24;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $photographer, ?int $eventId): array
    {
        $sales = PhotoSales::query()->where('photographer_id', $photographer->id);

        $events = Event::query()
            ->whereIn('id', (clone $sales)->distinct()->select('event_id'))
            ->orderByDesc('event_date')
            ->get(['id', 'name', 'event_date']);

        if ($eventId !== null && ! $events->contains('id', $eventId)) {
            $eventId = null;
        }

        $page = (clone $sales)
            ->when($eventId !== null, fn ($query) => $query->where('event_id', $eventId))
            ->groupBy('photo_id', 'event_id')
            ->selectRaw('photo_id, event_id, count(*) as times, max(sold_at) as last_sold_at')
            ->orderByDesc('last_sold_at')
            ->orderByDesc('photo_id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $photos = Photo::query()
            ->with('photographer.photographerProfile')
            ->whereKey(collect($page->items())->pluck('photo_id')->all())
            ->get()
            ->keyBy('id');
        $names = $events->pluck('name', 'id');

        return [
            'events' => $events->map(fn (Event $event): array => [
                'id' => $event->id,
                'name' => $event->name,
                'date' => $event->event_date->toDateString(),
            ])->all(),
            'eventId' => $eventId,
            'totals' => [
                'photos' => $page->total(),
                'sales' => (clone $sales)->when($eventId !== null, fn ($query) => $query->where('event_id', $eventId))->count(),
            ],
            'photos' => array_values(array_map(fn (stdClass $sale): array => [
                'id' => (int) $sale->photo_id,
                'thumb' => PhotoThumb::of($photos[$sale->photo_id]),
                // En grande, con marca de agua: solo las que vendió él (1.30).
                'view' => PublicPhoto::viewOf($photos[$sale->photo_id], $names[$sale->event_id] ?? ''),
                'event' => $names[$sale->event_id] ?? '',
                'times' => (int) $sale->times,
                'lastSoldAt' => CarbonImmutable::parse($sale->last_sold_at)->toIso8601String(),
            ], $page->items())),
            'pagination' => [
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
                'prevUrl' => $page->previousPageUrl(),
                'nextUrl' => $page->nextPageUrl(),
            ],
        ];
    }
}
