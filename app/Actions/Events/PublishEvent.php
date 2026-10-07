<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica un borrador: desde ahora los fotógrafos pueden inscribirse
 * (tarea 1.6) y el slug queda fijo.
 */
class PublishEvent
{
    /**
     * @throws ValidationException si falta algo para publicar.
     */
    public function handle(Event $event): Event
    {
        return DB::transaction(function () use ($event): Event {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if (! $event->isDraft()) {
                return $event;
            }

            $messages = [
                'cover' => __('Upload a cover before publishing.'),
                'cover_credit' => __('Add who took the cover photo.'),
            ];

            $missing = $event->missingForPublication();

            if ($missing !== []) {
                throw ValidationException::withMessages(array_intersect_key($messages, array_flip($missing)));
            }

            $event->status = EventStatus::Published;
            $event->published_at = now();
            $event->save();

            return $event;
        });
    }
}
