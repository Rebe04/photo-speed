<?php

namespace App\Support;

use App\Models\Photo;

/**
 * La miniatura de una foto, sin marca de agua, con su tamaño para la
 * proporción. La ven quien compró la foto (1.16) y su fotógrafo (1.17).
 */
final class PhotoThumb
{
    /**
     * @return array{src: string, width: int, height: int}
     */
    public static function of(Photo $photo): array
    {
        $width = max(1, (int) $photo->width);
        $height = max(1, (int) $photo->height);
        // El thumb se reduce por su lado corto, nunca se agranda.
        $scale = min(1, EventPhoto::THUMB_SIZE / min($width, $height));

        return [
            'src' => Media::disk()->url((string) $photo->thumb_path),
            'width' => (int) round($width * $scale),
            'height' => (int) round($height * $scale),
        ];
    }
}
