<?php

namespace App\Actions\Bibs;

use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\FacePerson;
use App\Models\User;
use App\Support\BibNumber;
use Illuminate\Validation\ValidationException;

/**
 * Asignarle a mano un dorsal a una persona del evento (docs/ESPECIFICACION.md
 * §5.1, tarea 1.35). La identificación por cara lo toma como evidencia
 * absoluta: el dorsal queda confirmado en todas sus fotos y sus lecturas
 * sin revisar en caras de otras personas se descartan. Un dorsal repetido
 * se asigna a cada persona que lo lleva.
 */
class AssignPersonBib
{
    /**
     * @param  string  $bibNumber  normalizado (BibNumber::normalize())
     */
    public function handle(Event $event, FacePerson $person, string $bibNumber, User $reviewer): FacePerson
    {
        $rules = $event->rules;

        if ($rules?->bib_min !== null && $rules->bib_max !== null
            && ! BibNumber::isInRange($bibNumber, $rules->bib_min, $rules->bib_max, BibNumber::MAX_LENGTH)) {
            throw ValidationException::withMessages([
                'bib_number' => __('The bibs of this event go from :min to :max.', [
                    'min' => BibNumber::pad($rules->bib_min, $rules->bib_digits),
                    'max' => BibNumber::pad($rules->bib_max, $rules->bib_digits),
                ]),
            ]);
        }

        // Sin caras (las borró el titular, 1.11d) no hay fotos que darle.
        if ($event->facesDeleted() || $person->faces_erased_at !== null) {
            throw ValidationException::withMessages([
                'bib_number' => __('The faces of this person were deleted.'),
            ]);
        }

        $person->forceFill([
            'assigned_bib_number' => $bibNumber,
            'bib_assigned_by' => $reviewer->id,
            'bib_assigned_at' => now(),
        ])->save();

        IdentifyBibsByFaceJob::request($event->id);

        return $person;
    }
}
