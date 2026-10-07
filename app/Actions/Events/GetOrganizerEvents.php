<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;
use App\Support\EventCover;

/**
 * Lista «Mis eventos» del organizador: los próximos y los más recientes
 * primero.
 */
class GetOrganizerEvents
{
    /**
     * @return list<array{id: int, name: string, sport: string, eventDate: string, city: string, status: string, cover: array<string, mixed>|null, coverStatus: string|null}>
     */
    public function handle(User $organizer): array
    {
        return array_values($organizer->events()
            ->with('sport')
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Event $event): array => [
                'id' => $event->id,
                'name' => $event->name,
                'sport' => $event->sport->name,
                'eventDate' => $event->event_date->toDateString(),
                'city' => $event->city,
                'status' => $event->status->value,
                'cover' => EventCover::picture($event),
                'coverStatus' => $event->cover_status?->value,
            ])
            ->all());
    }
}
