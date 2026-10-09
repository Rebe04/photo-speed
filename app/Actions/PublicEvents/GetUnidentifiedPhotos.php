<?php

namespace App\Actions\PublicEvents;

use App\Models\Event;
use App\Models\Photo;
use App\Support\PublicPhoto;

/**
 * Apartado de fotos no identificadas del evento (1.12, §4.3,
 * resources/js/pages/public/events/unidentified.tsx): las listas sin ningún
 * dorsal confirmado, también las revisadas sin dorsal visible. El
 * competidor revisa si sale en alguna y la compra suelta.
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
            ->unidentified()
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
