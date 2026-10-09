<?php

namespace App\Actions\PublicEvents;

use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Support\PublicPhoto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resultados de la búsqueda por dorsal (1.12, resources/js/pages/public/events/results.tsx).
 *
 * Solo cuenta el dorsal confirmado, lo haya leído el OCR, puesto el
 * organizador o el admin, o dado la cara (§4.3). Un dorsal sugerido no
 * muestra la foto hasta que lo confirman. Una foto con varios competidores
 * aparece al buscar cada uno. Sin paginar: el paquete cubre todas.
 */
class SearchPhotosByBib
{
    public function __construct(private readonly GetPublicEvent $publicEvent) {}

    /**
     * @param  string  $bib  normalizado con BibNumber
     * @return array{event: array<string, mixed>, bib: string, photos: list<array<string, mixed>>}
     */
    public function handle(Event $event, string $bib): array
    {
        $photos = Photo::query()
            ->whereBelongsTo($event)
            ->where('status', PhotoStatus::Ready)
            ->whereHas('bibDetections', fn (Builder $detections) => $detections
                ->where('bib_number', $bib)
                ->where('status', BibDetectionStatus::Confirmed))
            ->with('photographer.photographerProfile')
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id')
            ->get();

        return [
            'event' => $this->publicEvent->summary($event),
            'bib' => $bib,
            'photos' => array_values($photos->map(fn (Photo $photo): array => PublicPhoto::present($photo, $event->name))->all()),
        ];
    }
}
