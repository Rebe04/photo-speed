<?php

namespace App\Actions\Faces;

use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\BibFaceMatcher;
use App\Support\FaceRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Último paso de IndexFacesJob (docs/ESPECIFICACION.md §5.1, tarea 1.11b):
 * une cada cara de la foto a su persona del evento, asocia cada dorsal
 * leído a la cara que tiene encima y marca la foto como registrada.
 */
class AssignFacesToPeople
{
    /**
     * @param  array<string, array<string, float>>  $matches  FaceId de cada cara de la foto => [FaceId parecido => similitud]
     */
    public function handle(Photo $photo, array $matches): void
    {
        DB::transaction(function () use ($photo, $matches): void {
            // Las fotos de una persona se registran a la vez en varios workers:
            // con el evento bloqueado, dos caras iguales no crean dos personas.
            Event::query()->whereKey($photo->event_id)->lockForUpdate()->first();
            $locked = Photo::query()->whereKey($photo->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== PhotoStatus::Ready || $locked->faces_indexed_at !== null) {
                return;
            }

            $faces = $locked->faceDetections()->get();
            $others = $this->matchedFaces($locked, $matches);

            // Las nítidas primero: una borrosa de la misma foto no decide por ellas.
            foreach ($faces->sortByDesc('sharpness') as $face) {
                $this->assign($locked, $face, $this->candidates($face, $matches[$face->rekognition_face_id] ?? [], $others));
            }

            $this->linkBibs($locked, $faces);

            $locked->faces_indexed_at = now();
            $locked->save();
        });
    }

    /**
     * Las caras parecidas ya guardadas, de otras fotos. Una cara que
     * Rekognition tiene y nosotros no (un intento que se cayó a medias) se
     * ignora.
     *
     * @param  array<string, array<string, float>>  $matches
     * @return Collection<string, FaceDetection>
     */
    private function matchedFaces(Photo $photo, array $matches): Collection
    {
        $ids = collect($matches)->flatMap(fn (array $similarities): array => array_keys($similarities))->unique()->values()->all();

        return FaceDetection::query()
            ->whereIn('rekognition_face_id', $ids)
            ->where('photo_id', '!=', $photo->id)
            ->get()
            ->keyBy('rekognition_face_id');
    }

    /**
     * Las caras con las que esta se puede unir, de la más parecida a la
     * menos: solo si al menos una de las dos es nítida (§5.1).
     *
     * @param  array<string, float>  $similarities
     * @param  Collection<string, FaceDetection>  $others
     * @return list<FaceDetection>
     */
    private function candidates(FaceDetection $face, array $similarities, Collection $others): array
    {
        arsort($similarities);
        $candidates = [];

        foreach (array_keys($similarities) as $faceId) {
            $other = $others->get($faceId);

            if ($other !== null && (FaceRules::isSharp($face->sharpness) || FaceRules::isSharp($other->sharpness))) {
                $candidates[] = $other;
            }
        }

        return $candidates;
    }

    /**
     * La cara entra a la persona de la más parecida que ya tenga una,
     * primero entre las nítidas. Si
     * ninguna tiene, se crea una persona cuando hay una cara nítida de por
     * medio; una borrosa sola espera a que llegue una nítida que se le
     * parezca. Las parecidas que esperaban entran con ella.
     *
     * @param  list<FaceDetection>  $candidates
     */
    private function assign(Photo $photo, FaceDetection $face, array $candidates): void
    {
        // Primero las nítidas: una borrosa parecida a dos corredores no hace de puente entre ellos.
        $withPerson = collect($candidates)
            ->filter(fn (FaceDetection $other): bool => $other->face_person_id !== null)
            ->sortByDesc(fn (FaceDetection $other): bool => FaceRules::isSharp($other->sharpness));
        $personId = $face->face_person_id ?? $withPerson->first()?->face_person_id;

        if ($personId === null && (FaceRules::isSharp($face->sharpness) || $candidates !== [])) {
            $personId = FacePerson::query()->forceCreate(['event_id' => $photo->event_id])->id;
        }

        if ($personId === null) {
            return;
        }

        foreach ([$face, ...$candidates] as $member) {
            if ($member->face_person_id === null) {
                $member->face_person_id = $personId;
                $member->save();
            }
        }
    }

    /**
     * Cada dorsal leído, a la cara que tiene encima (o a ninguna).
     *
     * @param  Collection<int, FaceDetection>  $faces
     */
    private function linkBibs(Photo $photo, Collection $faces): void
    {
        $boxes = $faces->mapWithKeys(fn (FaceDetection $face): array => [$face->id => $face->bbox])->all();

        $photo->bibDetections()->whereNotNull('bbox')->get()->each(function (BibDetection $bib) use ($boxes): void {
            /** @var array{left: float, top: float, width: float, height: float} $box */
            $box = $bib->bbox;
            $bib->face_detection_id = BibFaceMatcher::faceFor($box, $boxes);
            $bib->save();
        });
    }
}
