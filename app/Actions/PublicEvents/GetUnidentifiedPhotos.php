<?php

namespace App\Actions\PublicEvents;

use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Support\PublicPhoto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Apartado de fotos no identificadas del evento (1.12, §4.3,
 * resources/js/pages/public/events/unidentified.tsx): las listas sin ningún
 * dorsal confirmado, también las revisadas sin dorsal visible. El
 * competidor revisa si sale en alguna y la compra suelta.
 *
 * En un evento sin dorsales (1.23) son todas las fotos listas del evento,
 * aunque tengan dorsales de antes de cambiarlo.
 */
class GetUnidentifiedPhotos
{
    public const int PER_PAGE = 24;

    public function __construct(private readonly GetPublicEvent $publicEvent) {}

    /**
     * @return array{event: array<string, mixed>, photos: list<array<string, mixed>>, pagination: array<string, mixed>}
     */
    public function handle(Event $event): array
    {
        $summary = $this->publicEvent->summary($event);

        // El total ya lo contó el resumen: en un evento grande es la consulta más cara.
        $photos = Photo::query()
            ->whereBelongsTo($event)
            ->when(
                $event->uses_bibs,
                fn (Builder $photos) => $photos->unidentified(),
                fn (Builder $photos) => $photos->where('status', PhotoStatus::Ready),
            )
            ->with('photographer.photographerProfile')
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE, total: $summary['unidentifiedCount'])
            ->withQueryString();

        return [
            'event' => $summary,
            'photos' => array_values(array_map(
                fn (Photo $photo): array => PublicPhoto::present($photo, $event->name),
                $photos->items(),
            )),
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
}
