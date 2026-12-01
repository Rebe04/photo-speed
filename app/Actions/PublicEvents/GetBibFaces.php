<?php

namespace App\Actions\PublicEvents;

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Support\PublicPhoto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Las caras de un dorsal, para «¿Cuál eres tú?» (docs/ESPECIFICACION.md
 * §4.3, tarea 1.36): las personas que tienen ese número leído sobre su cara,
 * de la que más veces a la que menos. No cuenta el dorsal que la cara le
 * repartió a sus demás fotos (origen `face`): ese es justo el que se
 * equivoca cuando el número quedó en la cara de otro en una foto de grupo.
 *
 * Si el organizador o el admin asignaron el dorsal a mano (1.35), son esas
 * personas y nadie más; y quien tiene otro dorsal asignado a mano no es cara
 * de este (readers). Un evento que borró sus caras no tiene ninguna.
 */
class GetBibFaces
{
    public const int MAX_FACES = 6;

    /**
     * @return list<int> las personas, de la que más lecturas tiene a la que menos
     */
    public function people(Event $event, string $bib): array
    {
        if ($event->facesDeleted()) {
            return [];
        }

        $assigned = array_values(array_map('intval', FacePerson::query()
            ->whereBelongsTo($event)
            ->where('assigned_bib_number', $bib)
            ->pluck('id')
            ->all()));

        $people = $assigned !== [] ? $this->withPhotos($assigned) : $this->readers($event, $bib)
            ->orderByDesc('readings')
            ->orderBy('person')
            ->limit(self::MAX_FACES)
            ->pluck('person')
            ->all();

        return array_values(array_map('intval', $people));
    }

    /**
     * Las personas con ese dorsal leído sobre su cara (por el OCR o a mano,
     * nunca el que repartió la cara) y en cuántas fotos (`person`,
     * `readings`). No cuenta quien tiene otro dorsal asignado a mano (1.35):
     * ya se confirmó que no lleva este, así que el número quedó sobre su cara
     * en una foto de grupo (el «026» sobre la cara del 319).
     *
     * @return Builder<BibDetection>
     */
    public function readers(Event $event, string $bib): Builder
    {
        return BibDetection::query()
            ->join('photos', 'photos.id', '=', 'bib_detections.photo_id')
            ->join('face_detections', 'face_detections.id', '=', 'bib_detections.face_detection_id')
            ->join('face_people', 'face_people.id', '=', 'face_detections.face_person_id')
            ->where('photos.event_id', $event->id)
            ->where('photos.status', PhotoStatus::Ready)
            ->where('bib_detections.bib_number', $bib)
            ->where('bib_detections.source', '!=', BibDetectionSource::Face)
            ->where('bib_detections.status', '!=', BibDetectionStatus::Rejected)
            ->where(fn (Builder $people) => $people
                ->whereNull('face_people.assigned_bib_number')
                ->orWhere('face_people.assigned_bib_number', $bib))
            ->groupBy('face_detections.face_person_id')
            ->selectRaw('face_detections.face_person_id as person, count(distinct bib_detections.photo_id) as readings');
    }

    /**
     * Las caras de una persona en fotos listas, de la que mejor la muestra a
     * la peor: primero las que tienen ese dorsal leído encima (por el OCR o a
     * mano, nunca el que repartió la cara) y, entre ellas, la más grande. Si
     * la cara juntó a dos personas (1.37), la más grande puede ser la de la
     * otra; la del dorsal leído es la de quien lo lleva.
     *
     * @return Builder<FaceDetection>
     */
    public static function bestFaces(int $person, ?string $bib): Builder
    {
        return FaceDetection::query()
            ->where('face_person_id', $person)
            ->whereHas('photo', fn (Builder $photos) => $photos->where('status', PhotoStatus::Ready))
            ->when($bib !== null, fn (Builder $faces) => $faces->orderByDesc(
                BibDetection::query()
                    ->selectRaw('count(*) > 0')
                    ->whereColumn('bib_detections.face_detection_id', 'face_detections.id')
                    ->where('bib_number', $bib)
                    ->where('source', '!=', BibDetectionSource::Face)
                    ->where('status', '!=', BibDetectionStatus::Rejected),
            ))
            ->orderByDesc('width_px')
            ->orderBy('id');
    }

    /**
     * Cada persona con la cara que mejor la muestra (bestFaces), recortada de
     * la vista previa con marca de agua (nunca de la versión para OCR), y en
     * cuántas fotos sale. Al navegador va el id de la cara, no el de la
     * persona: con él no se recorren personas (§6).
     *
     * @param  list<int>  $people
     * @return list<array{person: int, face: int, photoCount: int, crop: array<string, mixed>}>
     */
    public function present(array $people, ?string $bib = null): array
    {
        if ($people === []) {
            return [];
        }

        $counts = FaceDetection::query()
            ->join('photos', 'photos.id', '=', 'face_detections.photo_id')
            ->where('photos.status', PhotoStatus::Ready)
            ->whereIn('face_detections.face_person_id', $people)
            ->groupBy('face_detections.face_person_id')
            ->selectRaw('face_detections.face_person_id as person, count(distinct face_detections.photo_id) as photos')
            ->pluck('photos', 'person');

        $faces = [];

        foreach ($people as $person) {
            /** @var FaceDetection|null $face */
            $face = self::bestFaces($person, $bib)
                ->with('photo:id,preview_path,width,height')
                ->whereHas('photo', fn (Builder $photos) => $photos->whereNotNull('preview_path'))
                ->first();

            if ($face !== null) {
                $faces[] = [
                    'person' => $person,
                    'face' => $face->id,
                    'photoCount' => (int) ($counts[$person] ?? 0),
                    'crop' => PublicPhoto::face($face->photo, $face->bbox),
                ];
            }
        }

        return $faces;
    }

    /**
     * La persona de esa cara, si es una de las del dorsal.
     */
    public function personOfFace(Event $event, string $bib, int $faceId): ?int
    {
        $person = FaceDetection::query()
            ->whereKey($faceId)
            ->whereHas('photo', fn ($photos) => $photos->whereBelongsTo($event)->where('status', PhotoStatus::Ready))
            ->value('face_person_id');

        return $person !== null && in_array((int) $person, $this->people($event, $bib), true) ? (int) $person : null;
    }

    /**
     * Las asignadas que todavía salen en fotos listas, de la que más sale a
     * la que menos.
     *
     * @param  list<int>  $people
     * @return list<int>
     */
    private function withPhotos(array $people): array
    {
        return array_values(array_map('intval', FaceDetection::query()
            ->join('photos', 'photos.id', '=', 'face_detections.photo_id')
            ->where('photos.status', PhotoStatus::Ready)
            ->whereIn('face_detections.face_person_id', $people)
            ->groupBy('face_detections.face_person_id')
            ->selectRaw('face_detections.face_person_id as person, count(distinct face_detections.photo_id) as photos')
            ->orderByDesc('photos')
            ->orderBy('person')
            ->limit(self::MAX_FACES)
            ->pluck('person')
            ->all()));
    }
}
