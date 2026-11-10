<?php

namespace App\Actions\Events;

use App\Models\Event;

/**
 * Guarda los datos del evento. En borrador el slug sigue al nombre y la
 * fecha; publicado queda fijo para no romper los enlaces.
 */
class UpdateEvent
{
    public function __construct(private readonly GenerateEventSlug $generateSlug) {}

    /**
     * @param  array{name: string, sport_id: int, event_date: string, start_time: string, city: string, venue: string, cover_credit: string|null, has_minors: bool, uses_bibs: bool}  $data
     */
    public function handle(Event $event, array $data): Event
    {
        $event->fill($data);

        if ($event->isDraft() && $event->isDirty(['name', 'event_date'])) {
            $event->slug = $this->generateSlug->handle($event->name, $event->event_date, $event->id);
        }

        $event->save();

        return $event;
    }
}
