<?php

namespace App\Actions\Bibs;

use App\Actions\Bibs\Concerns\LocksReadyPhoto;
use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Models\BibDetection;
use App\Models\Photo;
use App\Models\User;
use App\Support\BibNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Poner un dorsal a mano en una foto (docs/ESPECIFICACION.md §5, tarea
 * 1.11). Queda confirmado y con origen `manual`, que DetectBibsJob nunca
 * reemplaza.
 *
 * Corregir es lo mismo con la lectura equivocada en $replaces: se rechaza y
 * el número nuevo hereda su recuadro y su cara, porque es el mismo dorsal en
 * la foto.
 */
class AddPhotoBib
{
    use LocksReadyPhoto;

    /**
     * @param  string  $bibNumber  normalizado (BibNumber::normalize())
     */
    public function handle(Photo $photo, string $bibNumber, User $reviewer, ?BibDetection $replaces = null): BibDetection
    {
        $rules = $photo->event->rules;

        if ($rules?->bib_min !== null && $rules->bib_max !== null
            && ! BibNumber::isInRange($bibNumber, $rules->bib_min, $rules->bib_max, BibNumber::MAX_LENGTH)) {
            throw ValidationException::withMessages([
                'bib_number' => __('The bibs of this event go from :min to :max.', ['min' => $rules->bib_min, 'max' => $rules->bib_max]),
            ]);
        }

        $detection = DB::transaction(function () use ($photo, $bibNumber, $reviewer, $replaces): BibDetection {
            $photo = $this->lockReadyPhoto($photo);
            $replaces = $replaces !== null ? $this->lockDetection($photo, $replaces) : null;

            /** @var BibDetection|null $existing */
            $existing = $photo->bibDetections()->where('bib_number', $bibNumber)->lockForUpdate()->first();

            if ($existing?->status === BibDetectionStatus::Confirmed && $existing->id !== $replaces?->id) {
                throw ValidationException::withMessages([
                    'bib_number' => __('This photo already has bib :bib.', ['bib' => $bibNumber]),
                ]);
            }

            if ($replaces !== null && $replaces->id !== $existing?->id) {
                $replaces->forceFill([
                    'status' => BibDetectionStatus::Rejected,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => now(),
                ])->save();
            }

            // Si el número ya estaba (sugerido o rechazado), se reusa su fila: un dorsal una vez por foto.
            $detection = $existing ?? new BibDetection;
            $detection->forceFill([
                'photo_id' => $photo->id,
                'bib_number' => $bibNumber,
                'confidence' => null,
                'bbox' => $existing->bbox ?? $replaces?->bbox,
                'face_detection_id' => $existing->face_detection_id ?? $replaces?->face_detection_id,
                'source' => BibDetectionSource::Manual,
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
