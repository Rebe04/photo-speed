<?php

namespace App\Actions\Photos;

use App\Enums\BibDetectionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\PhotographerPhotoFilter;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Support\BibNumber;
use App\Support\Media;
use App\Support\PhotoThumb;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * Props de «Mis fotos» (resources/js/pages/photographer/photos/index.tsx,
 * tarea 1.17b): las fotos que el fotógrafo subió a un evento, solo las suyas
 * y solo para verlas, con sus dorsales confirmados. Los identifican el
 * organizador y el admin (§12, decisión 16).
 *
 * No dice cuántas veces se vendió cada foto: con los dorsales al lado diría
 * quién la compró (§12, decisión 22). Eso queda en «Fotos vendidas».
 */
class GetPhotographerPhotos
{
    public const int PER_PAGE = 48;

    /** Validez del enlace a la versión para OCR, para ampliar la foto. */
    public const int ZOOM_MINUTES = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $photographer, ?int $eventId, ?PhotographerPhotoFilter $filter, ?string $bib): array
    {
        $events = $this->events($photographer);
        $event = $this->chosenEvent($events, $photographer, $eventId);

        $base = [
            'events' => $events->map(fn (Event $candidate): array => [
                'id' => $candidate->id,
                'name' => $candidate->name,
                'date' => $candidate->event_date->toDateString(),
            ])->values()->all(),
        ];

        if ($event === null) {
            return [...$base, 'event' => null];
        }

        $mine = fn (): Builder => Photo::query()
            ->where('event_id', $event->id)
            ->where('photographer_id', $photographer->id);

        $counts = [];

        foreach (PhotographerPhotoFilter::cases() as $case) {
            $query = $mine();
            $case->apply($query);
            $counts[$case->value] = $query->count();
        }

        $bib = $bib === null ? null : BibNumber::normalize($bib);
        // La búsqueda reemplaza el apartado.
        $filter = $bib === null ? ($filter ?? PhotographerPhotoFilter::All) : PhotographerPhotoFilter::All;

        $query = $mine();

        if ($bib !== null) {
            // Buscar un dorsal es buscar entre las identificadas: los otros
            // apartados no tienen dorsales confirmados.
            $query->where('status', PhotoStatus::Ready)->whereHas('bibDetections', fn (Builder $detections) => $detections
                ->where('status', BibDetectionStatus::Confirmed)
                ->where('bib_number', $bib));
        } else {
            $filter->apply($query);
        }

        $photos = $query
            ->with(['bibDetections' => fn (Relation $detections) => $detections->where('status', BibDetectionStatus::Confirmed)])
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            ...$base,
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'slug' => $event->slug,
                'date' => $event->event_date->toDateString(),
                'uploadOpen' => $photographer->can('uploadPhotos', $event) && $event->acceptsUploadsAt(),
                // Sin dorsales (1.23) las fotos no se clasifican por dorsal.
                'usesBibs' => $event->uses_bibs,
            ],
            'filter' => $filter->value,
            'bib' => $bib,
            'counts' => $counts,
            'duplicates' => $mine()->where('status', PhotoStatus::Duplicate)->count(),
            'photos' => array_values(array_map(fn (Photo $photo): array => $this->photo($photo, $event->uses_bibs, $event->rules?->bib_min !== null ? $event->rules->bib_digits : null), $photos->items())),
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
     * Los eventos donde subió fotos o está aprobado (aunque todavía no haya
     * subido), el más reciente primero.
     *
     * @return Collection<int, Event>
     */
    private function events(User $photographer): Collection
    {
        return Event::query()
            ->where(fn (Builder $query) => $query
                ->whereHas('photos', fn (Builder $photos) => $photos->where('photographer_id', $photographer->id))
                ->orWhereHas('enrollments', fn (Builder $enrollments) => $enrollments
                    ->where('user_id', $photographer->id)
                    ->where('status', EnrollmentStatus::Approved)))
            ->with('rules')
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * El evento pedido, si es uno de los suyos. Si no, el más reciente donde
     * ya subió fotos y, si todavía no ha subido, el más reciente.
     *
     * @param  Collection<int, Event>  $events
     */
    private function chosenEvent(Collection $events, User $photographer, ?int $eventId): ?Event
    {
        $requested = $eventId === null ? null : $events->firstWhere('id', $eventId);

        if ($requested !== null) {
            return $requested;
        }

        $withPhotos = Photo::query()
            ->where('photographer_id', $photographer->id)
            ->whereIn('event_id', $events->pluck('id'))
            ->distinct()
            ->pluck('event_id');

        return $events->first(fn (Event $event): bool => $withPhotos->contains($event->id)) ?? $events->first();
    }

    /**
     * Una foto lista sin dorsal es «sin identificar», salvo en un evento
     * sin dorsales (1.23): ahí solo está lista.
     *
     * @return array<string, mixed>
     */
    private function photo(Photo $photo, bool $usesBibs, ?int $bibDigits): array
    {
        $bibs = $photo->bibDetections
            ->sortBy(fn (BibDetection $detection): int => (int) $detection->bib_number)
            ->values();

        return [
            'id' => $photo->id,
            'name' => $photo->original_name,
            'state' => match ($photo->status) {
                PhotoStatus::Ready => match (true) {
                    $bibs->isNotEmpty() => 'identified',
                    $usesBibs => 'unidentified',
                    default => 'ready',
                },
                PhotoStatus::Failed => 'failed',
                default => 'processing',
            },
            'takenAt' => $photo->taken_at?->toIso8601String(),
            'width' => $photo->width,
            'height' => $photo->height,
            'thumb' => $photo->thumb_path !== null ? PhotoThumb::of($photo) : null,
            // La versión para OCR (1920 px, sin marca de agua) es privada,
            // como en la identificación de dorsales (GetBibReview). Nunca el
            // original: ese solo lo descarga quien compró la foto.
            'zoomUrl' => $photo->ocr_path !== null && in_array($photo->status, [PhotoStatus::Processed, PhotoStatus::Ready], true)
                ? Media::disk()->temporaryUrl($photo->ocr_path, now()->addMinutes(self::ZOOM_MINUTES))
                : null,
            'bibs' => array_values($bibs->map(fn (BibDetection $detection): array => [
                'id' => $detection->id,
                // Como se imprime en el evento («005», 1.34); solo se muestra.
                'number' => BibNumber::pad((int) $detection->bib_number, $bibDigits),
                'bbox' => $detection->bbox,
            ])->all()),
        ];
    }
}
