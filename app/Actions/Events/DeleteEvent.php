<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Support\EventCover;
use App\Support\Media;

/**
 * Borra un borrador con su portada. Los eventos publicados no se borran
 * (EventPolicy::delete).
 */
class DeleteEvent
{
    public function handle(Event $event): void
    {
        $directory = EventCover::directory($event);

        $event->delete();

        Media::disk()->deleteDirectory($directory);
    }
}
