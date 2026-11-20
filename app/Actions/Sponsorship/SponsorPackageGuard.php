<?php

namespace App\Actions\Sponsorship;

use App\Enums\EventStatus;
use App\Models\Event;

/**
 * Si el organizador puede comprar un paquete de fotos para su evento
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b): en borrador, y así activa el
 * modo patrocinado, o en un evento que ya es patrocinado, para agrandar el
 * cupo. Un evento publicado normal no pasa a patrocinado por su cuenta.
 */
final class SponsorPackageGuard
{
    /**
     * Por qué no puede comprar, o null si puede.
     */
    public static function reason(Event $event): ?string
    {
        if ($event->status === EventStatus::Closed) {
            return __('This event is closed.');
        }

        if (! $event->isDraft() && ! $event->sponsored) {
            return __('Only a draft event can become sponsored. Write to us if you need it.');
        }

        return null;
    }
}
