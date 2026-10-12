<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publica un borrador: desde ahora los fotógrafos pueden inscribirse
 * (tarea 1.6), el slug queda fijo y la comisión de la plataforma también:
 * la global vigente al publicar.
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
                'start_time' => __('Add the start time of the event.'),
                'cover' => __('Upload a cover before publishing.'),
                'cover_credit' => __('Add who took the cover photo.'),
                'rules' => __('Set the event rules before publishing.'),
                'prices' => __('The prices are below the platform minimum. Update them in the rules.'),
            ];

            $missing = $event->missingForPublication();

            if ($missing !== []) {
                throw ValidationException::withMessages(array_intersect_key($messages, array_flip($missing)));
            }

            $event->rules?->forceFill(['platform_fee_bps' => PlatformSetting::current()->platform_fee_bps])->save();

            $event->status = EventStatus::Published;
            $event->published_at = now();
            $event->save();

            return $event;
        });
    }
}
