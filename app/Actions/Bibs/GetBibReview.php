<?php

namespace App\Actions\Bibs;

use App\Enums\BibDetectionStatus;
use App\Enums\BibReviewFilter;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\Photo;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;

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
            $counts[$case->value] = $this->query($event, $case)->count();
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
            ->with(['bibDetections.reviewer', 'photographer.photographerProfile'])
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
            'photos' => array_values(array_map(fn (Photo $photo): array => $this->photo($photo, $sold), $photos->items())),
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
     * @param  array<int, string>  $sold  dorsales comprados en paquete en este evento
     * @return array<string, mixed>
     */
    private function photo(Photo $photo, array $sold): array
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
        ];
    }
}
