<?php

namespace App\Actions\Bibs\Concerns;

use App\Enums\PhotoStatus;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\BibDetection;
use App\Models\Photo;
use Illuminate\Validation\ValidationException;

/**
 * El organizador y el admin pueden estar en la misma foto a la vez: cada
 * cambio de dorsales la bloquea primero, como DetectBibsJob.
 */
trait LocksReadyPhoto
{
    /**
     * Llamar dentro de una transacción.
     */
    private function lockReadyPhoto(Photo $photo): Photo
    {
        $locked = Photo::query()->whereKey($photo->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== PhotoStatus::Ready) {
            throw ValidationException::withMessages(['photo' => __('This photo is not available to identify bibs.')]);
        }

        return $locked;
    }

    /**
     * La lectura tal como está ahora, y solo si es de esta foto.
     */
    private function lockDetection(Photo $photo, BibDetection $detection): BibDetection
    {
        return $photo->bibDetections()->whereKey($detection->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Con un dorsal confirmado la foto deja de estar «sin dorsal visible».
     */
    private function clearWithoutBibMark(Photo $photo): void
    {
        $photo->forceFill(['bibs_reviewed_at' => null, 'bibs_reviewed_by' => null])->save();
    }

    /**
     * Lo que decide una persona cambia el dorsal de las caras de la foto:
     * se vuelve a calcular la identificación por cara del evento (1.11c).
     * Llamar después de la transacción.
     */
    private function reidentifyByFace(Photo $photo): void
    {
        if ($photo->faceDetections()->exists()) {
            IdentifyBibsByFaceJob::request($photo->event_id);
        }
    }
}
