<?php

namespace App\Actions\Bibs;

use App\Actions\Bibs\Concerns\LocksReadyPhoto;
use App\Enums\BibDetectionStatus;
use App\Models\BibDetection;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Confirmar una lectura del OCR (sugerida, o rechazada antes por error): la
 * foto aparece al buscar ese dorsal (docs/ESPECIFICACION.md §5, tarea 1.11).
 * Conserva su origen y su confianza.
 */
class ConfirmBibDetection
{
    use LocksReadyPhoto;

    public function handle(Photo $photo, BibDetection $detection, User $reviewer): BibDetection
    {
        $detection = DB::transaction(function () use ($photo, $detection, $reviewer): BibDetection {
            $photo = $this->lockReadyPhoto($photo);
            $detection = $this->lockDetection($photo, $detection);

            $detection->forceFill([
                'status' => BibDetectionStatus::Confirmed,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            $this->clearWithoutBibMark($photo);

            return $detection;
        });

        $this->reidentifyByFace($photo);

        return $detection;
    }
}
