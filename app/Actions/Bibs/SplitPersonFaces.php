<?php

namespace App\Actions\Bibs;

use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Separar caras de una persona (docs/ESPECIFICACION.md §5.1, tarea 1.37):
 * Rekognition a veces da por iguales a dos corredores parecidos (la misma
 * gorra y las mismas gafas). El organizador o el admin eligen las caras que
 * no son y quedan como una persona nueva, sin dorsal, que recuerda de quién
 * se separó para poder volver a unirla (JoinSplitPerson).
 *
 * No toca Rekognition: las caras siguen en la colección del evento y solo
 * cambia a qué persona pertenecen. La identificación por cara vuelve a
 * correr: la persona nueva pierde el dorsal que la cara le repartió y recibe
 * el que se leyó sobre sus caras, si hay. Lo revisado a mano no cambia, y lo
 * ya vendido tampoco (§3.3: sus fotos quedaron en `entitlement_photos`).
 */
class SplitPersonFaces
{
    /**
     * @param  list<int>  $faceIds
     */
    public function handle(Event $event, FacePerson $person, array $faceIds, User $reviewer): FacePerson
    {
        if ($event->facesDeleted() || $person->faces_erased_at !== null) {
            throw ValidationException::withMessages(['faces' => __('The faces of this person were deleted.')]);
        }

        $split = DB::transaction(function () use ($event, $person, $faceIds, $reviewer): FacePerson {
            // Como al registrar caras (AssignFacesToPeople): con el evento
            // bloqueado, una foto que se registra no une caras a medias.
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            $faces = FaceDetection::query()->where('face_person_id', $person->id);
            $chosen = (clone $faces)->whereKey($faceIds)->pluck('id');

            if ($chosen->count() !== count($faceIds)) {
                throw ValidationException::withMessages(['faces' => __('Some of these faces are no longer of this person. Reload the page.')]);
            }

            if ($faces->count() === $chosen->count()) {
                throw ValidationException::withMessages(['faces' => __('Leave at least one face in this person. If they are all of the same person, there is nothing to split: assign their bib.')]);
            }

            $split = FacePerson::query()->forceCreate([
                'event_id' => $event->id,
                'split_from_id' => $person->id,
                'split_by' => $reviewer->id,
                'split_at' => now(),
            ]);

            FaceDetection::query()->whereKey($chosen)->update(['face_person_id' => $split->id, 'updated_at' => now()]);

            return $split;
        });

        IdentifyBibsByFaceJob::request($event->id);

        return $split;
    }
}
