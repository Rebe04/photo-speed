<?php

namespace App\Support;

use App\Models\Photo;

/**
 * Una foto comprada en «Mis compras» y en la orden pagada (1.16), y la que
 * entregan el admin y el organizador (1.30), con la forma del tipo
 * PurchasedPhoto de React (resources/js/types/purchases.ts): su thumb, que
 * no lleva marca de agua, el enlace para descargar el original y la foto en
 * grande, que es la vista previa con marca (PublicPhoto::viewOf). El
 * original nunca llega al navegador sin pasar por ese enlace.
 *
 * Necesita `event` y `photographer.photographerProfile` cargados.
 */
final class PurchasedPhoto
{
    /**
     * @return array{id: int, takenAt: string|null, thumb: array{src: string, width: int, height: int}, downloadUrl: string, view: array<string, mixed>|null}
     */
    public static function present(Photo $photo, string $downloadUrl): array
    {
        return [
            'id' => $photo->id,
            'takenAt' => $photo->exif['takenAt'] ?? null,
            'thumb' => PhotoThumb::of($photo),
            'downloadUrl' => $downloadUrl,
            'view' => PublicPhoto::viewOf($photo, $photo->event->name),
        ];
    }
}
