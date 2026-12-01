<?php

namespace App\Actions\Bibs;

use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Volver a unir» (docs/ESPECIFICACION.md §5.1, tarea 1.37): deshace una
 * separación. Todas las caras de la persona separada, también las que le
 * llegaron después en fotos nuevas, vuelven a la persona de la que se separó,
 * y la separada se borra. Su dorsal asignado a mano, si tenía, se pierde: el
 * que manda es el de la persona de origen.
 *
 * No se une una persona que alguien ya compró en paquete (su orden la
 * necesita, §3.3), ni una cuya persona de origen ya no existe o borró sus
 * caras (1.11d).
 */
class JoinSplitPerson
{
    public function handle(Event $event, FacePerson $person): FacePerson
    {
        $origin = $person->splitFrom;

        if ($origin === null || $event->facesDeleted() || $person->faces_erased_at !== null || $origin->faces_erased_at !== null) {
            throw ValidationException::withMessages(['join' => __('This person can no longer be joined back.')]);
        }

        if ($person->orderItems()->exists()) {
            throw ValidationException::withMessages(['join' => __('Someone already bought the package of this person: it can no longer be joined back.')]);
        }

        DB::transaction(function () use ($event, $person, $origin): void {
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            FaceDetection::query()->where('face_person_id', $person->id)->update(['face_person_id' => $origin->id, 'updated_at' => now()]);
            // Las que se separaron de esta se podrán unir a la de origen.
            FacePerson::query()->where('split_from_id', $person->id)->update(['split_from_id' => $origin->id]);

            $person->delete();
        });

        IdentifyBibsByFaceJob::request($event->id);

        return $origin;
    }
}
