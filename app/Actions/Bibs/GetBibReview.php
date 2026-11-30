<?php

namespace App\Actions\Bibs;

use App\Enums\BibDetectionStatus;
use App\Enums\BibReviewFilter;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Props de la identificación de dorsales de un evento (tarea 1.11), la misma
 * para el organizador y el admin: las fotos de un apartado
 * (BibReviewFilter), en el orden en que se tomaron, con sus lecturas.
 *
 * Sin apartado elegido abre en las que tienen sugerencias, que se resuelven
 * más rápido, y si no hay, en las que no tienen.
 */
class GetBibReview
{
    public const int PER_PAGE = 24;

    /** Validez del enlace a la versión para OCR, para ampliar la foto. */
    public const int ZOOM_MINUTES = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, ?BibReviewFilter $filter): array
    {
        $event->loadMissing('rules');

        $counts = [];

        foreach (BibReviewFilter::cases() as $case) {
            $counts[$case->value] = $case === BibReviewFilter::Assigned
                ? $this->assignedPeople($event)->count()
                : $this->query($event, $case)->count();
        }

        $filter ??= match (true) {
            $counts[BibReviewFilter::SoldBibs->value] > 0 => BibReviewFilter::SoldBibs,
            $counts[BibReviewFilter::Suggested->value] > 0 || $counts[BibReviewFilter::Unsuggested->value] === 0 => BibReviewFilter::Suggested,
            default => BibReviewFilter::Unsuggested,
        };

        $sold = BibReviewFilter::soldBibNumbers()
            ->where('orders.event_id', $event->id)
            ->distinct()
            ->pluck('bib_number')
            ->map(fn (mixed $bib): string => (string) $bib)
            ->all();

        $photos = $this->query($event, $filter)
            ->with([
                'bibDetections.reviewer',
                'photographer.photographerProfile',
                // Las caras con persona, para asignarles un dorsal (1.35).
                'faceDetections' => fn (Relation $faces) => $faces->whereNotNull('face_person_id')->orderBy('id'),
                'faceDetections.person:id,bib_number,assigned_bib_number',
            ])
            // Las fotos de un mismo comprador seguidas: se revisan más rápido.
            ->when($filter === BibReviewFilter::SoldBibs, fn (Builder $query) => $query->orderBy(
                BibDetection::query()
                    ->selectRaw('min(lpad(bib_number, 10, \'0\'))')
                    ->whereColumn('photo_id', 'photos.id')
                    ->where('status', BibDetectionStatus::Suggested)
                    ->whereIn('bib_number', $sold),
            ))
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $photoCounts = $this->photoCounts(collect($photos->items())
            ->flatMap(fn (Photo $photo) => $photo->faceDetections->pluck('face_person_id'))
            ->filter()
            ->unique()
            ->values()
            ->all());

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'bibMin' => $event->rules?->bib_min,
                'bibMax' => $event->rules?->bib_max,
                // Cifras de los dorsales si se imprimen con ceros (1.34).
                'bibDigits' => $event->rules?->bib_min !== null ? $event->rules->bib_digits : null,
            ],
            'filter' => $filter->value,
            'counts' => $counts,
            'photos' => array_values(array_map(fn (Photo $photo): array => $this->photo($photo, $sold, $photoCounts), $photos->items())),
            // Apartado «Asignados a mano» (1.35): las personas, no fotos.
            'assignments' => $filter === BibReviewFilter::Assigned ? $this->assignments($event) : [],
            'pagination' => [
                'currentPage' => $photos->currentPage(),
                'lastPage' => $photos->lastPage(),
                'from' => $photos->firstItem(),
                'to' => $photos->lastItem(),
                'total' => $photos->total(),
                'prevUrl' => $photos->previousPageUrl(),
                'nextUrl' => $photos->nextPageUrl(),
            ],
        ];
    }

    /**
     * @return Builder<Photo>
     */
    private function query(Event $event, BibReviewFilter $filter): Builder
    {
        $query = Photo::query()->where('event_id', $event->id);
        $filter->apply($query);

        return $query;
    }

    /**
     * Las personas del evento con un dorsal asignado a mano (1.35).
     *
     * @return Builder<FacePerson>
     */
    private function assignedPeople(Event $event): Builder
    {
        return FacePerson::query()->where('event_id', $event->id)->whereNotNull('assigned_bib_number');
    }

    /**
     * En cuántas fotos listas sale cada persona: ayuda a ver si la cara junta
     * a dos corredores (una persona con muchas más fotos de las normales).
     *
     * @param  array<mixed>  $people  ids de las personas
     * @return array<int, int> persona => fotos
     */
    private function photoCounts(array $people): array
    {
        if ($people === []) {
            return [];
        }

        /** @var array<int, int> */
        return FaceDetection::query()
            ->join('photos', 'photos.id', '=', 'face_detections.photo_id')
            ->where('photos.status', PhotoStatus::Ready)
            ->whereIn('face_detections.face_person_id', $people)
            ->groupBy('face_detections.face_person_id')
            ->selectRaw('face_detections.face_person_id as person, count(distinct face_detections.photo_id) as photos')
            ->pluck('photos', 'person')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * El apartado «Asignados a mano» (1.35): cada persona con su dorsal,
     * quién y cuándo se lo asignó, en cuántas fotos sale y su cara más
     * grande, para reconocerla.
     *
     * @return list<array<string, mixed>>
     */
    private function assignments(Event $event): array
    {
        $people = $this->assignedPeople($event)
            ->with('bibAssigner:id,name')
            ->orderByRaw('lpad(assigned_bib_number, 10, \'0\')')
            ->orderBy('id')
            ->get();
        $photoCounts = $this->photoCounts($people->pluck('id')->all());
        $disk = Media::disk();

        return array_values($people->map(function (FacePerson $person) use ($photoCounts, $disk): array {
            /** @var FaceDetection|null $face */
            $face = FaceDetection::query()
                ->with('photo:id,ocr_path,width,height')
                ->where('face_person_id', $person->id)
                ->whereHas('photo', fn (Builder $photos) => $photos->where('status', PhotoStatus::Ready))
                ->orderByDesc('width_px')
                ->first();

            return [
                'personId' => $person->id,
                'bib' => (string) $person->assigned_bib_number,
                'assignedBy' => $person->bibAssigner?->name,
                'assignedAt' => $person->bib_assigned_at?->toIso8601String(),
                'photoCount' => $photoCounts[$person->id] ?? 0,
                'face' => $face?->photo->ocr_path !== null ? [
                    'bbox' => $face->bbox,
                    // Para recortarla sin deformarla.
                    'width' => $face->photo->width,
                    'height' => $face->photo->height,
                    'imageUrl' => $disk->temporaryUrl($face->photo->ocr_path, now()->addMinutes(self::ZOOM_MINUTES)),
                ] : null,
            ];
        })->all());
    }

    /**
     * @param  array<int, string>  $sold  dorsales comprados en paquete en este evento
     * @param  array<int, int>  $photoCounts  persona => fotos donde sale
     * @return array<string, mixed>
     */
    private function photo(Photo $photo, array $sold, array $photoCounts): array
    {
        $disk = Media::disk();
        $order = [BibDetectionStatus::Suggested, BibDetectionStatus::Confirmed, BibDetectionStatus::Rejected];

        $bibs = $photo->bibDetections
            ->sortBy([
                fn (BibDetection $a, BibDetection $b): int => array_search($a->status, $order, true) <=> array_search($b->status, $order, true),
                fn (BibDetection $a, BibDetection $b): int => (int) $a->bib_number <=> (int) $b->bib_number,
            ])
            ->values();

        return [
            'id' => $photo->id,
            'name' => $photo->original_name,
            'photographer' => $photo->photographer->photographerProfile->display_name ?? $photo->photographer->name,
            'takenAt' => $photo->taken_at?->toIso8601String(),
            'width' => $photo->width,
            'height' => $photo->height,
            'thumbUrl' => $photo->thumb_path !== null ? $disk->url($photo->thumb_path) : null,
            // La versión para OCR (1920 px, sin marca de agua) es privada: el
            // thumb no alcanza para leer un dorsal pequeño y la vista previa
            // lleva la marca encima. No es el original.
            'zoomUrl' => $photo->ocr_path !== null
                ? $disk->temporaryUrl($photo->ocr_path, now()->addMinutes(self::ZOOM_MINUTES))
                : null,
            'withoutBib' => $photo->bibs_reviewed_at !== null,
            'bibs' => array_values($bibs->map(fn (BibDetection $detection): array => [
                'id' => $detection->id,
                'number' => $detection->bib_number,
                // Lo que leyó el OCR, con sus ceros (1.34); null a mano o por cara.
                'detectedText' => $detection->detected_text,
                'status' => $detection->status->value,
                'source' => $detection->source->value,
                'confidence' => $detection->confidence,
                'bbox' => $detection->bbox,
                'reviewedBy' => $detection->reviewer?->name,
                'sold' => in_array($detection->bib_number, $sold, true),
            ])->all()),
            // Las caras con persona (1.35): en proporciones de la versión para
            // OCR, como los recuadros de los dorsales.
            'faces' => array_values($photo->faceDetections
                ->filter(fn (FaceDetection $face): bool => $face->person !== null)
                ->map(fn (FaceDetection $face): array => [
                    'id' => $face->id,
                    'personId' => (int) $face->face_person_id,
                    'bbox' => $face->bbox,
                    // El que le asignaron a mano y el que decidió la cara.
                    'assignedBib' => $face->person?->assigned_bib_number,
                    'personBib' => $face->person?->bib_number,
                    'photoCount' => $photoCounts[(int) $face->face_person_id] ?? 0,
                ])->all()),
        ];
    }
}
