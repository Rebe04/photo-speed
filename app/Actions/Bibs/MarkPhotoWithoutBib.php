<?php

namespace App\Actions\Bibs;

use App\Actions\Bibs\Concerns\LocksReadyPhoto;
use App\Enums\BibDetectionStatus;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marcar una foto como revisada sin dorsal visible (público, paisaje,
 * espalda): sale de las pendientes (docs/ESPECIFICACION.md §5, tarea 1.11).
 * Para el competidor sigue siendo no identificada (§4.3). Las lecturas que
 * quedaban sugeridas se rechazan.
 */
class MarkPhotoWithoutBib
{
    use LocksReadyPhoto;

    public function handle(Photo $photo, User $reviewer): void
    {
        DB::transaction(function () use ($photo, $reviewer): void {
            $photo = $this->lockReadyPhoto($photo);

            if ($photo->bibDetections()->where('status', BibDetectionStatus::Confirmed)->exists()) {
                throw ValidationException::withMessages(['photo' => __('This photo already has a confirmed bib.')]);
            }

            $photo->bibDetections()
                ->where('status', BibDetectionStatus::Suggested)
                ->update([
                    'status' => BibDetectionStatus::Rejected,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => now(),
                    'updated_at' => now(),
                ]);

            $photo->forceFill(['bibs_reviewed_at' => now(), 'bibs_reviewed_by' => $reviewer->id])->save();
        });

        $this->reidentifyByFace($photo);
    }
}
