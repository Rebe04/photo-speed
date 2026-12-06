<?php

namespace App\Actions\Bibs;

use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Models\Event;

/**
 * Props de la identificación de dorsales del admin (tarea 1.11): los eventos
 * con fotos listas, primero los que tienen más fotos pendientes. Los
 * eventos sin dorsales (1.23) no están: no tienen qué identificar.
 */
class GetBibReviewEvents
{
    public const int PER_PAGE = 25;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $events = Event::query()
            // Un cancelado (1.41) ya no vende: no hay qué identificar.
            ->whereNotIn('status', [EventStatus::Draft, EventStatus::Cancelled])
            ->where('uses_bibs', true)
            ->whereHas('photos', fn ($photos) => $photos->where('status', PhotoStatus::Ready))
            ->with('organizer.organizerProfile')
            ->withCount([
                'photos as pending_count' => fn ($photos) => $photos->pendingBibReview(),
                'photos as ready_count' => fn ($photos) => $photos->where('status', PhotoStatus::Ready),
            ])
            ->orderByDesc('pending_count')
            ->orderByDesc('event_date')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);

        return [
            'events' => array_values(array_map(fn (Event $event): array => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'eventDate' => $event->event_date->toDateString(),
                'city' => $event->city,
                'organizer' => $event->organizer->organizerProfile->organization_name ?? $event->organizer->name,
                'pendingCount' => (int) $event->getAttribute('pending_count'),
                'readyCount' => (int) $event->getAttribute('ready_count'),
            ], $events->items())),
            'pagination' => [
                'currentPage' => $events->currentPage(),
                'lastPage' => $events->lastPage(),
                'prevUrl' => $events->previousPageUrl(),
                'nextUrl' => $events->nextPageUrl(),
            ],
        ];
    }
}
