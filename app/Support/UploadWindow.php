<?php

namespace App\Support;

use App\Enums\EventStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Ventana de subida de fotos de un evento (Event::acceptsUploadsAt), con el
 * motivo para el fotógrafo cuando está cerrada.
 */
class UploadWindow
{
    /**
     * @param  string  $key  campo del error de validación
     *
     * @throws ValidationException si el evento no recibe fotos en ese momento.
     */
    public static function ensureOpen(Event $event, ?CarbonImmutable $at = null, string $key = 'files'): void
    {
        $at ??= now();

        if ($event->acceptsUploadsAt($at)) {
            return;
        }

        $opensAt = $event->uploadOpensAt();
        $isActive = in_array($event->status, [EventStatus::Published, EventStatus::Selling], true);

        throw ValidationException::withMessages([
            $key => $isActive && $opensAt !== null && $at->lessThan($opensAt)
                ? __('You can upload photos from the start of the event, :date.', [
                    'date' => $opensAt->translatedFormat('j \\d\\e F, g:i a'),
                ])
                : __('The upload deadline for this event has passed.'),
        ]);
    }
}
