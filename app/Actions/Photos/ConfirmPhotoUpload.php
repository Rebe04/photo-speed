<?php

namespace App\Actions\Photos;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhotoJob;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use App\Support\EventPhoto;
use App\Support\Media;
use App\Support\UploadWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El navegador avisa que terminó de subir una foto (docs/ESPECIFICACION.md
 * §4.2). Se comprueba el archivo, se cobra el cupo y se crea la foto en
 * `uploaded`, que encola el pipeline (ProcessPhotoJob).
 *
 * Es idempotente: confirmar dos veces la misma ruta devuelve la misma foto,
 * sin cobrar el cupo de nuevo. Un archivo que no se acepta se borra.
 *
 * El superadmin sube a nombre de un fotógrafo (1.38) con `$uploadedBy`: se
 * salta la ventana de subida, no el cupo. La foto guarda quién la subió y
 * queda en el log.
 */
class ConfirmPhotoUpload
{
    /**
     * @return array{photo: Photo, photosLeft: int|null}
     *
     * @throws ValidationException si el archivo no está, pesa de más, llegó
     *                             después del cierre de la subida o no cabe
     *                             en el cupo.
     */
    public function handle(Event $event, User $photographer, string $path, string $originalName, ?User $uploadedBy = null): array
    {
        $event->loadMissing('rules');

        $existing = Photo::query()->where('original_path', $path)->first();

        if ($existing !== null) {
            return ['photo' => $existing, 'photosLeft' => $this->enrollment($event, $photographer)->uploadsLeft()];
        }

        $disk = Media::disk();

        if (! $disk->exists($path)) {
            throw ValidationException::withMessages(['path' => __('We could not find the uploaded photo. Try again.')]);
        }

        $size = $disk->size($path);

        if ($size > EventPhoto::MAX_BYTES) {
            $disk->delete($path);

            throw ValidationException::withMessages([
                'path' => __('Each photo can weigh up to :size MB.', ['size' => EventPhoto::MAX_BYTES / 1024 / 1024]),
            ]);
        }

        // Cuenta cuándo terminó de subir, no cuándo confirma: una foto que
        // llegó a tiempo no se pierde porque la confirmación tardó (hasta un
        // día: después la borra uploads:prune).
        try {
            if ($uploadedBy === null) {
                UploadWindow::ensureOpen($event, CarbonImmutable::createFromTimestamp($disk->lastModified($path), config('app.timezone')), 'path');
            }
        } catch (ValidationException $exception) {
            $disk->delete($path);

            throw $exception;
        }

        $result = DB::transaction(function () use ($event, $photographer, $path, $originalName, $size, $uploadedBy): array|string {
            // El cupo del evento patrocinado es de todos sus fotógrafos
            // (§3.6): el evento bloqueado, para que dos no se pasen a la vez.
            // Siempre el evento antes que la inscripción.
            if ($event->sponsored) {
                Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            }

            $enrollment = EventPhotographer::query()
                ->where('event_id', $event->id)
                ->where('user_id', $photographer->id)
                ->lockForUpdate()
                ->firstOrFail();
            $enrollment->setRelation('event', $event);

            // Con la inscripción bloqueada, otra confirmación de la misma
            // ruta ya terminó o espera a esta.
            $existing = Photo::query()->where('original_path', $path)->first();

            if ($existing !== null) {
                return ['photo' => $existing, 'photosLeft' => $enrollment->uploadsLeft()];
            }

            if ($enrollment->uploadsLeft() === 0) {
                return CreatePhotoUploads::limitReached($enrollment);
            }

            $photo = new Photo;
            $photo->event_id = $event->id;
            $photo->photographer_id = $photographer->id;
            $photo->uploaded_by = $uploadedBy?->id;
            $photo->original_path = $path;
            $photo->original_name = $originalName;
            $photo->size_bytes = $size;
            $photo->status = PhotoStatus::Uploaded;
            $photo->save();

            $enrollment->increment('photos_count');

            ProcessPhotoJob::dispatch($photo)->afterCommit();

            return ['photo' => $photo, 'photosLeft' => $enrollment->uploadsLeft()];
        });

        if (is_string($result)) {
            $disk->delete($path);

            throw ValidationException::withMessages(['path' => $result]);
        }

        if ($uploadedBy !== null && $result['photo']->wasRecentlyCreated) {
            Log::info('A super admin uploaded a photo for a photographer.', [
                'admin' => $uploadedBy->id,
                'photographer' => $photographer->id,
                'event' => $event->id,
                'photo' => $result['photo']->id,
            ]);
        }

        return $result;
    }

    private function enrollment(Event $event, User $photographer): EventPhotographer
    {
        $enrollment = EventPhotographer::query()
            ->where('event_id', $event->id)
            ->where('user_id', $photographer->id)
            ->firstOrFail();
        $enrollment->setRelation('event', $event);

        return $enrollment;
    }
}
