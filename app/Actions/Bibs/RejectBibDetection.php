<?php

namespace App\Actions\Bibs;

use App\Actions\Bibs\Concerns\LocksReadyPhoto;
use App\Enums\BibDetectionStatus;
use App\Models\BibDetection;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Descartar un dorsal de la foto, sugerido o confirmado (docs/ESPECIFICACION.md
 * §5, tarea 1.11). La fila queda como `rejected`, con quién lo descartó: la
 * foto deja de aparecer al buscar ese dorsal.
 */
class RejectBibDetection
{
    use LocksReadyPhoto;

    public function handle(Photo $photo, BibDetection $detection, User $reviewer): BibDetection
    {
        $detection = DB::transaction(function () use ($photo, $detection, $reviewer): BibDetection {
            $photo = $this->lockReadyPhoto($photo);
            $detection = $this->lockDetection($photo, $detection);

            $detection->forceFill([
                'status' => BibDetectionStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            return $detection;
        });

        $this->reidentifyByFace($photo);

        return $detection;
    }
}
