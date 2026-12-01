<?php

namespace App\Actions\Bibs;

use App\Actions\PublicEvents\GetBibFaces;
use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de «Caras de la persona» (docs/ESPECIFICACION.md §5.1, tarea 1.37),
 * las mismas para el organizador y el admin: todas las caras de una persona,
 * recortadas de la versión para OCR y en el orden en que se tomaron las
 * fotos (las ráfagas de un mismo corredor quedan juntas), con el número que
 * el OCR leyó sobre cada una. Una cara con otro número leído encima suele
 * ser de otra persona.
 */
class GetPersonFaces
{
    public const int PER_PAGE = 36;

    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, FacePerson $person): array
    {
        $event->loadMissing('rules');
        $person->loadMissing(['splitFrom', 'splitter:id,name']);
        $bib = $person->assigned_bib_number ?? $person->bib_number;

        $faces = $this->faces($person->id)
            ->with('photo:id,original_name,taken_at,ocr_path,width,height')
            ->join('photos', 'photos.id', '=', 'face_detections.photo_id')
            ->select('face_detections.*')
            ->orderByRaw('photos.taken_at is null, photos.taken_at')
            ->orderBy('photos.id')
            ->orderBy('face_detections.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $readings = BibDetection::query()
            ->whereIn('face_detection_id', collect($faces->items())->pluck('id'))
            ->where('source', '!=', BibDetectionSource::Face)
            ->where('status', '!=', BibDetectionStatus::Rejected)
            ->get(['face_detection_id', 'bib_number'])
            ->groupBy('face_detection_id');

        $origin = $person->splitFrom;

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'bibDigits' => $event->rules?->bib_min !== null ? $event->rules->bib_digits : null,
            ],
            'person' => [
                'id' => $person->id,
                'bib' => $bib,
                'assigned' => $person->assigned_bib_number !== null,
                'faceCount' => $faces->total(),
                'readCount' => $bib !== null ? $this->readCount($person->id, $bib) : 0,
                'splitAt' => $person->split_at?->toIso8601String(),
                'splitBy' => $person->splitter?->name,
                'origin' => $origin !== null ? $this->summary($origin) : null,
            ],
            'splits' => array_values($person->splits()->orderBy('id')->get()->map(fn (FacePerson $split): array => $this->summary($split))->all()),
            'faces' => array_values(array_map(fn (FaceDetection $face): array => [
                'id' => $face->id,
                'photoName' => $face->photo->original_name,
                'takenAt' => $face->photo->taken_at?->toIso8601String(),
                ...$this->crop($face),
                'readBibs' => $readings->get($face->id)?->pluck('bib_number')->unique()->sortBy(fn (string $number): int => (int) $number)->values()->all() ?? [],
            ], $faces->items())),
            'pagination' => [
                'currentPage' => $faces->currentPage(),
                'lastPage' => $faces->lastPage(),
                'from' => $faces->firstItem(),
                'to' => $faces->lastItem(),
                'total' => $faces->total(),
                'prevUrl' => $faces->previousPageUrl(),
                'nextUrl' => $faces->nextPageUrl(),
            ],
        ];
    }

    /**
     * Una persona en una línea: su dorsal, cuántas caras tiene, en cuántas se
     * leyó un dorsal (el buscado o, si no, el suyo) y la que mejor la muestra.
     *
     * @return array<string, mixed>
     */
    public function summary(FacePerson $person, ?string $searched = null): array
    {
        $bib = $person->assigned_bib_number ?? $person->bib_number;
        $readBib = $searched ?? $bib;
        /** @var FaceDetection|null $face */
        $face = GetBibFaces::bestFaces($person->id, $readBib)
            ->with('photo:id,ocr_path,width,height')
            ->whereHas('photo', fn (Builder $photos) => $photos->whereNotNull('ocr_path'))
            ->first();

        return [
            'id' => $person->id,
            'bib' => $bib,
            'assigned' => $person->assigned_bib_number !== null,
            'faceCount' => $this->faces($person->id)->count(),
            'readBib' => $readBib,
            'readCount' => $readBib !== null ? $this->readCount($person->id, $readBib) : 0,
            'face' => $face !== null ? $this->crop($face) : null,
        ];
    }

    /**
     * Las caras de la persona en fotos listas con versión para OCR.
     *
     * @return Builder<FaceDetection>
     */
    private function faces(int $person): Builder
    {
        return FaceDetection::query()
            ->where('face_detections.face_person_id', $person)
            ->whereHas('photo', fn (Builder $photos) => $photos->where('status', PhotoStatus::Ready)->whereNotNull('ocr_path'));
    }

    /**
     * En cuántas de sus caras se leyó ese dorsal (por el OCR o a mano).
     */
    private function readCount(int $person, string $bib): int
    {
        return $this->faces($person)
            ->whereHas('bibDetections', fn (Builder $bibs) => $bibs
                ->where('bib_number', $bib)
                ->where('source', '!=', BibDetectionSource::Face)
                ->where('status', '!=', BibDetectionStatus::Rejected))
            ->count();
    }

    /**
     * El recorte de una cara, sobre la versión para OCR (1920 px, sin marca
     * de agua) con un enlace temporal, como en la revisión de dorsales.
     *
     * @return array{bbox: array<string, float>, width: int|null, height: int|null, imageUrl: string}
     */
    private function crop(FaceDetection $face): array
    {
        /** @var array<string, float> $bbox */
        $bbox = $face->bbox;

        return [
            'bbox' => $bbox,
            'width' => $face->photo->width,
            'height' => $face->photo->height,
            'imageUrl' => Media::disk()->temporaryUrl((string) $face->photo->ocr_path, now()->addMinutes(GetBibReview::ZOOM_MINUTES)),
        ];
    }
}
