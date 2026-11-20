<?php

namespace App\Actions\Photos;

use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use App\Support\EventPhoto;
use App\Support\UploadWindow;

/**
 * Props de resources/js/pages/photographer/events/upload.tsx: la ventana de
 * subida, el cupo del fotógrafo y las fotos que ya subió, para que el
 * subidor no las vuelva a subir (docs/ESPECIFICACION.md §4.2).
 */
class GetPhotoUploader
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, User $photographer): array
    {
        $event->loadMissing('rules');
        $enrollment = EventPhotographer::query()
            ->where('event_id', $event->id)
            ->where('user_id', $photographer->id)
            ->firstOrFail();
        $enrollment->setRelation('event', $event);
        // Sin aceptar el compartido del evento no sube (§3.5, 1.27b).
        // Ni sin aceptar el modo del evento que cambió el superadmin (§3.6, 1.28).
        $closedReason = UploadWindow::closedReason($event)
            ?? ($enrollment->needsSharedDiscountAcceptance() ? __('Accept the shared discount of the event to upload photos.') : null)
            ?? ($enrollment->needsSponsoredAcceptance() ? __('Accept the new conditions of the event to upload photos.') : null);
        $eventLeft = $event->sponsoredPhotosLeft();

        return [
            'event' => [
                'id' => $event->id,
                'slug' => $event->slug,
                'name' => $event->name,
                'eventDate' => $event->event_date->toDateString(),
            ],
            'window' => [
                'isOpen' => $closedReason === null,
                'closedReason' => $closedReason,
                // Se acepta en la página del evento.
                'needsSharedDiscount' => $enrollment->needsSharedDiscountAcceptance(),
                'needsSponsored' => $enrollment->needsSponsoredAcceptance(),
                'closesAt' => $event->uploadClosesAt()?->toIso8601String(),
            ],
            'quota' => [
                'used' => $enrollment->photos_count,
                'max' => $event->rules?->max_photos_per_photographer,
                // El cupo del evento patrocinado, de todos sus fotógrafos (§3.6).
                'eventLeft' => $eventLeft,
                'eventFull' => $eventLeft === 0 ? CreatePhotoUploads::eventFull($event) : null,
            ],
            'limits' => [
                'maxBytes' => EventPhoto::MAX_BYTES,
                'batchSize' => EventPhoto::BATCH_SIZE,
                'mimeTypes' => array_keys(EventPhoto::MIME_TYPES),
            ],
            // Nombre en la cámara y peso: el subidor salta los archivos que
            // ya están, por si el fotógrafo vuelve a arrastrar la carpeta.
            'uploaded' => $event->photos()
                ->where('photographer_id', $photographer->id)
                ->orderBy('id')
                ->get(['original_name', 'size_bytes'])
                ->map(fn (Photo $photo): array => ['name' => $photo->original_name, 'size' => $photo->size_bytes])
                ->all(),
        ];
    }
}
