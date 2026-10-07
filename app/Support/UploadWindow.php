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
        $reason = self::closedReason($event, $at);

        if ($reason !== null) {
            throw ValidationException::withMessages([$key => $reason]);
        }
    }

    /**
     * Por qué el evento no recibe fotos en ese momento, o null si las recibe.
     */
    public static function closedReason(Event $event, ?CarbonImmutable $at = null): ?string
    {
        $at ??= now();

        if ($event->acceptsUploadsAt($at)) {
            return null;
        }

        $opensAt = $event->uploadOpensAt();
        $isActive = in_array($event->status, [EventStatus::Published, EventStatus::Selling], true);

        return $isActive && $opensAt !== null && $at->lessThan($opensAt)
            ? __('Uploads open on :date, at the start of the event.', [
                'date' => $opensAt->translatedFormat('j \\d\\e F, g:i a'),
            ])
            : __('The upload deadline for this event has passed.');
    }
}
