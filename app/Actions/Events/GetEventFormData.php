<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Sport;
use App\Models\User;
use App\Support\EventCover;

/**
 * Props del formulario del evento (resources/js/pages/organizer/events).
 */
class GetEventFormData
{
    /**
     * Deportes activos y, si el evento usa uno desactivado, también ese.
     *
     * @return list<array{id: int, name: string}>
     */
    public function sports(?Event $event = null): array
    {
        return array_values(Sport::query()
            ->where(fn ($query) => $query->where('is_active', true)
                ->when($event !== null, fn ($query) => $query->orWhere('id', $event?->sport_id)))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Sport $sport): array => ['id' => $sport->id, 'name' => $sport->name])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    public function event(Event $event, User $user): array
    {
        return [
            'id' => $event->id,
            'name' => $event->name,
            'sportId' => $event->sport_id,
            'eventDate' => $event->event_date->toDateString(),
            // HH:MM, como <input type="time">.
            'startTime' => $event->start_time === null ? null : substr($event->start_time, 0, 5),
            'city' => $event->city,
            'venue' => $event->venue,
            'coverCredit' => $event->cover_credit,
            'hasMinors' => $event->has_minors,
            'usesBibs' => $event->uses_bibs,
            // Patrocinado: sin cupones (§3.6, 1.28).
            'sponsored' => $event->sponsored,
            'status' => $event->status->value,
            'publishedAt' => $event->published_at?->toIso8601String(),
            'cover' => EventCover::picture($event),
            'coverStatus' => $event->cover_status?->value,
            // La página pública llega en la 1.12; la dirección ya es definitiva al publicar.
            'publicUrl' => url("/eventos/{$event->slug}"),
            'missingForPublication' => $event->missingForPublication(),
            'can' => [
                'publish' => $user->can('publish', $event),
                'delete' => $user->can('delete', $event),
            ],
        ];
    }
}
