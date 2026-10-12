<?php

namespace App\Support;

use App\Models\Photo;

/**
 * Una foto comprada en «Mis compras» y en la orden pagada (1.16), con la
 * forma del tipo PurchasedPhoto de React (resources/js/types/purchases.ts):
 * su thumb, que no lleva marca de agua, y el enlace para descargar el
 * original. El original nunca llega al navegador sin pasar por ese enlace.
 */
final class PurchasedPhoto
{
    /**
     * @return array{id: int, takenAt: string|null, thumb: array{src: string, width: int, height: int}, downloadUrl: string}
     */
    public static function present(Photo $photo, string $downloadUrl): array
    {
        return [
            'id' => $photo->id,
            'takenAt' => $photo->exif['takenAt'] ?? null,
            'thumb' => PhotoThumb::of($photo),
            'downloadUrl' => $downloadUrl,
        ];
    }
}
