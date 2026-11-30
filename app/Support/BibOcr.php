<?php

namespace App\Support;

use App\Models\Photo;
use Aws\Rekognition\RekognitionClient;
use RuntimeException;

/**
 * Lo que Rekognition DetectText lee en la versión para OCR de una foto
 * (docs/ESPECIFICACION.md §5). Lo usan DetectBibsJob y, para volver a leer
 * una foto ya lista, RereadBibsJob (1.34). Qué es un dorsal lo decide
 * BibReader.
 */
class BibOcr
{
    /**
     * @return list<array<string, mixed>> `TextDetections` de la respuesta
     */
    public static function detect(RekognitionClient $rekognition, Photo $photo): array
    {
        // La versión para OCR: sin marca de agua y nunca el original de alta
        // resolución. Pesa alrededor de 1 MB, bajo el límite de 5 MB en bytes.
        $image = $photo->ocr_path !== null ? Media::disk()->get($photo->ocr_path) : null;

        if ($image === null) {
            throw new RuntimeException("The OCR version of photo {$photo->id} could not be read.");
        }

        $result = $rekognition->detectText([
            'Image' => ['Bytes' => $image],
            'Filters' => ['WordFilter' => ['MinConfidence' => BibReader::SUGGESTED_BPS / 100]],
        ]);

        /** @var list<array<string, mixed>> $detections */
        $detections = $result['TextDetections'] ?? [];

        return $detections;
    }
}
