<?php

namespace App\Support;

use App\Enums\BibDetectionStatus;

/**
 * Convierte lo que leyó Rekognition DetectText en los dorsales de una foto
 * (docs/ESPECIFICACION.md §5): solo palabras que son números, dentro del
 * rango del evento y con confianza suficiente.
 *
 * @phpstan-type BibReading array{bib_number: string, confidence: int, bbox: array{left: float, top: float, width: float, height: float}|null, status: BibDetectionStatus}
 */
class BibReader
{
    /** Desde esta confianza (en puntos básicos) el dorsal queda confirmado. */
    public const int CONFIRMED_BPS = 8000;

    /** Desde esta confianza queda sugerido para que lo revise el fotógrafo; por debajo se descarta. */
    public const int SUGGESTED_BPS = 6000;

    /**
     * Sin rango de dorsales, cifras máximas de un dorsal: así no se toman
     * años, horas o teléfonos de los pendones.
     */
    public const int MAX_DIGITS_WITHOUT_RANGE = 6;

    /**
     * @param  iterable<array<string, mixed>>  $textDetections  `TextDetections` de la respuesta de DetectText
     * @return list<BibReading> un dorsal una sola vez, con su lectura más confiable
     */
    public static function read(iterable $textDetections, ?int $bibMin, ?int $bibMax): array
    {
        $bibs = [];

        foreach ($textDetections as $detection) {
            // Las líneas (LINE) repiten las mismas palabras.
            if (($detection['Type'] ?? null) !== 'WORD') {
                continue;
            }

            $number = BibNumber::normalize((string) ($detection['DetectedText'] ?? ''));
            $confidence = (int) round((float) ($detection['Confidence'] ?? 0) * 100);

            if ($number === null
                || $confidence < self::SUGGESTED_BPS
                || ! BibNumber::isInRange($number, $bibMin, $bibMax, self::MAX_DIGITS_WITHOUT_RANGE)) {
                continue;
            }

            if (isset($bibs[$number]) && $bibs[$number]['confidence'] >= $confidence) {
                continue;
            }

            $bibs[$number] = [
                'bib_number' => $number,
                'confidence' => $confidence,
                'bbox' => self::bbox($detection['Geometry']['BoundingBox'] ?? null),
                'status' => $confidence >= self::CONFIRMED_BPS ? BibDetectionStatus::Confirmed : BibDetectionStatus::Suggested,
            ];
        }

        return array_values($bibs);
    }

    /**
     * Recuadro en proporciones de la imagen (0 a 1), como lo entrega Rekognition.
     *
     * @return array{left: float, top: float, width: float, height: float}|null
     */
    private static function bbox(mixed $box): ?array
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
