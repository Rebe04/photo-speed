<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\User;

/**
 * Crea el evento en borrador. La portada se sube después, en la edición.
 */
class CreateEvent
{
    public function __construct(private readonly GenerateEventSlug $generateSlug) {}

    /**
     * @param  array{name: string, sport_id: int, event_date: string, start_time: string, city: string, venue: string, cover_credit: string|null, has_minors: bool, uses_bibs: bool}  $data
     */
    public function handle(User $organizer, array $data): Event
    {
        $event = new Event($data);
        $event->organizer_id = $organizer->id;
        $event->slug = $this->generateSlug->handle($event->name, $event->event_date);
        $event->save();

        return $event;
    }
}
