<?php

namespace App\Support;

/**
 * Recuadro de Rekognition en proporciones de la imagen (0 a 1): sirve para
 * cualquier tamaño de la foto.
 *
 * @phpstan-type Box array{left: float, top: float, width: float, height: float}
 */
class BoundingBox
{
    /**
     * @return Box|null
     */
    public static function fromRekognition(mixed $box): ?array
    {
        if (! is_array($box)) {
            return null;
        }

        return [
            'left' => round((float) ($box['Left'] ?? 0), 4),
            'top' => round((float) ($box['Top'] ?? 0), 4),
            'width' => round((float) ($box['Width'] ?? 0), 4),
            'height' => round((float) ($box['Height'] ?? 0), 4),
        ];
    }
}
