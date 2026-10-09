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

    /**
     * El recuadro como se guarda en la base de datos (`bbox` de
     * `bib_detections` y `face_detections`).
     *
     * @return Box|null
     */
    public static function fromStored(mixed $box): ?array
    {
        if (! is_array($box)) {
            return null;
        }

        return [
            'left' => (float) ($box['left'] ?? 0),
            'top' => (float) ($box['top'] ?? 0),
            'width' => (float) ($box['width'] ?? 0),
            'height' => (float) ($box['height'] ?? 0),
        ];
    }
}
