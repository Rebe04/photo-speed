<?php

namespace App\Actions\Photos;

use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Support\EventPhoto;
use App\Support\Media;
use App\Support\UploadWindow;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * URLs prefirmadas para que el navegador suba un lote de fotos directo al
 * disco de medios (docs/ESPECIFICACION.md §4.2). El servidor no recibe los
 * archivos: solo la confirmación de cada uno (ConfirmPhotoUpload).
 *
 * Una URL no reserva cupo: el cupo se cobra al confirmar.
 *
 * El superadmin sube a nombre de un fotógrafo (1.38) con `$uploadedBy`: se
 * salta la ventana de subida, no el cupo ni lo que el fotógrafo tiene que
 * aceptar.
 */
class CreatePhotoUploads
{
    private const int EXPIRATION_MINUTES = 15;

    /**
     * @param  list<array{name: string, content_type: string, size: int}>  $files
     * @return array{uploads: list<array{name: string, path: string, url: string, headers: array<string, mixed>}>, photosLeft: int|null}
     *
     * @throws ValidationException si la subida está cerrada, falta aceptar el
     *                             compartido del evento o el lote no cabe en el cupo.
     */
    public function handle(Event $event, User $photographer, array $files, ?User $uploadedBy = null): array
    {
        $event->loadMissing('rules');
        $enrollment = EventPhotographer::query()
            ->where('event_id', $event->id)
            ->where('user_id', $photographer->id)
            ->firstOrFail();
        $enrollment->setRelation('event', $event);

        if ($uploadedBy === null) {
            UploadWindow::ensureOpen($event);
        }

        // El organizador activó o subió el compartido del evento (§3.5, 1.27b).
        if ($enrollment->needsSharedDiscountAcceptance()) {
            throw ValidationException::withMessages(['files' => __('Accept the shared discount of the event to upload photos.')]);
        }

        // El superadmin cambió el modo del evento (§3.6, 1.28).
        if ($enrollment->needsSponsoredAcceptance()) {
            throw ValidationException::withMessages(['files' => __('Accept the new conditions of the event to upload photos.')]);
        }

        $photosLeft = $enrollment->uploadsLeft();

        if ($photosLeft !== null && count($files) > $photosLeft) {
            throw ValidationException::withMessages([
                'files' => $photosLeft === 0
                    ? self::limitReached($enrollment)
                    : trans_choice('You can upload :count more photo to this event.|You can upload :count more photos to this event.', $photosLeft),
            ]);
        }

        $disk = Media::disk();
        $expiresAt = now()->addMinutes(self::EXPIRATION_MINUTES);

        $uploads = array_map(function (array $file) use ($disk, $event, $photographer, $expiresAt): array {
            $path = EventPhoto::originalPath($event->id, $photographer->id, (string) Str::uuid());

            ['url' => $url, 'headers' => $headers] = $disk->temporaryUploadUrl(
                $path,
                $expiresAt,
                ['ContentType' => $file['content_type']],
            );

            return ['name' => $file['name'], 'path' => $path, 'url' => $url, 'headers' => $headers];
        }, $files);

        return ['uploads' => $uploads, 'photosLeft' => $photosLeft];
    }

    /**
     * Por qué el fotógrafo ya no sube más fotos: llegó a su máximo, o el
     * evento patrocinado llegó a las fotos que pagó el organizador (§3.6).
     */
    public static function limitReached(EventPhotographer $enrollment): string
    {
        if ($enrollment->photosLeft() === 0) {
            return __('You reached the photo limit for this event.');
        }

        return self::eventFull($enrollment->event);
    }

    /**
     * Por qué el evento patrocinado ya no recibe fotos: llegó a las que
     * pagó el organizador, o todavía no pagó ninguna (§3.6).
     */
    public static function eventFull(Event $event): string
    {
        return $event->sponsorPackages()->approved()->exists()
            ? __('The event reached the photos paid by the organizer.')
            : __('The organizer has not paid for the photos of this event yet.');
    }
}
