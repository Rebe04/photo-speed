<?php

namespace App\Actions\Purchases;

use App\Actions\PublicEvents\GetPublicEvent;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoAccess;

/**
 * Lo que la cuenta compró en un evento, en «Mis compras» (§4.3, tarea 1.16):
 * todas sus fotos para descargar y cómo va cada paquete. Si no compró nada
 * en el evento, para ella no existe.
 */
class GetPurchasedEvent
{
    public function __construct(
        private readonly GetPublicEvent $publicEvent,
        private readonly GetPurchase $purchase,
        private readonly RequestPhotoArchive $archives,
    ) {}

    /**
     * @return array{event: array<string, mixed>, photos: list<array<string, mixed>>, packages: list<array<string, mixed>>, archive: array<string, mixed>|null}
     */
    public function handle(User $buyer, Event $event): array
    {
        $entitlements = PhotoAccess::entitlements($buyer, $event->id)->get();

        abort_if($entitlements->isEmpty(), 404);

        return [
            'event' => $this->publicEvent->summary($event),
            ...$this->purchase->handle($entitlements, fn (Photo $photo): string => route('purchases.download', $photo)),
            'archive' => $this->archive($buyer, $event),
        ];
    }

    /**
     * «Descargar todas» (2.11): cuántas fotos lleva el ZIP y cómo va el
     * último que se pidió con esas mismas fotos. Con una sola foto no hace falta.
     *
     * @return array<string, mixed>|null
     */
    private function archive(User $buyer, Event $event): ?array
    {
        $photoIds = $this->archives->photoIds($buyer, $event);

        if (count($photoIds) < 2) {
            return null;
        }

        $archive = $this->archives->current($buyer, $event, $photoIds);

        return [
            'photoCount' => count($photoIds),
            'status' => $archive?->status->value,
            'sizeBytes' => $archive?->isAvailable() ? $archive->size_bytes : null,
            'requestUrl' => route('purchases.archive.store', $event),
            'downloadUrl' => $archive?->isAvailable() ? route('purchases.archive.download', $archive) : null,
        ];
    }
}
