<?php

namespace App\Actions\Bibs;

use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Unir» (docs/ESPECIFICACION.md §5.1, tarea 1.37): varias personas del
 * evento que son la misma quedan como una sola. Pasa cuando se separaron
 * caras de una misma corredora en varias veces (el 660, página por página) o
 * cuando Rekognition no unió sus fotos.
 *
 * Se queda la que alguien compró en paquete (su orden la necesita, §3.3) o,
 * si ninguna, la que tiene más caras; las demás le pasan sus caras y se
 * borran. Su dorsal asignado a mano, si alguna lo tiene, pasa a la que se
 * queda. No se unen dos compradas, dos con dorsales asignados distintos ni
 * una que borró sus caras (1.11d). No toca Rekognition, y la identificación
 * por cara vuelve a correr.
 */
class MergePeople
{
    /**
     * @param  list<int>  $personIds
     * @return array{person: FacePerson, merged: int} la que se queda y cuántas se unieron
     */
    public function handle(Event $event, array $personIds): array
    {
        $people = FacePerson::query()
            ->whereBelongsTo($event)
            ->whereKey($personIds)
            ->withCount(['faceDetections', 'orderItems'])
            ->get();

        if (count($personIds) < 2 || $people->count() !== count($personIds)) {
            throw ValidationException::withMessages(['people' => __('Choose at least two people of this event.')]);
        }

        if ($event->facesDeleted() || $people->contains(fn (FacePerson $person): bool => $person->faces_erased_at !== null)) {
            throw ValidationException::withMessages(['people' => __('The faces of one of these people were deleted.')]);
        }

        $bought = $people->filter(fn (FacePerson $person): bool => $person->order_items_count > 0);

        if ($bought->count() > 1) {
            throw ValidationException::withMessages(['people' => __('More than one of these people was bought in a package: they cannot be joined.')]);
        }

        $assigned = $people->pluck('assigned_bib_number')->filter()->unique();

        if ($assigned->count() > 1) {
            throw ValidationException::withMessages(['people' => __('These people have different bibs assigned by hand: remove one first.')]);
        }

        /** @var FacePerson $keep */
        $keep = $bought->first() ?? $people->sortBy([['face_detections_count', 'desc'], ['id', 'asc']])->first();
        $others = $people->reject(fn (FacePerson $person): bool => $person->is($keep));
        $otherIds = $others->modelKeys();

        DB::transaction(function () use ($event, $keep, $others, $otherIds): void {
            // Como al separar: con el evento bloqueado, una foto que se registra no une caras a medias.
            Event::query()->whereKey($event->id)->lockForUpdate()->first();

            FaceDetection::query()->whereIn('face_person_id', $otherIds)->update(['face_person_id' => $keep->id, 'updated_at' => now()]);
            // Las que se separaron de las que se borran se podrán unir a la que se queda.
            FacePerson::query()->whereIn('split_from_id', $otherIds)->whereKeyNot($keep->id)->update(['split_from_id' => $keep->id]);

            if (in_array($keep->split_from_id, $otherIds, true)) {
                $keep->split_from_id = null;
            }

            $source = $others->first(fn (FacePerson $person): bool => $person->assigned_bib_number !== null);

            if ($keep->assigned_bib_number === null && $source !== null) {
                $keep->forceFill([
                    'assigned_bib_number' => $source->assigned_bib_number,
                    'bib_assigned_by' => $source->bib_assigned_by,
                    'bib_assigned_at' => $source->bib_assigned_at,
                ]);
            }

            $keep->save();
            FacePerson::query()->whereKey($otherIds)->delete();
        });

        IdentifyBibsByFaceJob::request($event->id);

        return ['person' => $keep, 'merged' => count($otherIds) + 1];
    }
}
