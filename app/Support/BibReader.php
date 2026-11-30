<?php

namespace App\Support;

use App\Enums\BibDetectionStatus;

/**
 * Convierte lo que leyó Rekognition DetectText en los dorsales de una foto
 * (docs/ESPECIFICACION.md §5): solo palabras que son números, dentro del
 * rango del evento, con las cifras de sus dorsales (1.34) y con confianza
 * suficiente.
 *
 * @phpstan-type BibReading array{bib_number: string, detected_text: string|null, confidence: int, bbox: array{left: float, top: float, width: float, height: float}|null, status: BibDetectionStatus}
 */
class BibReader
{
    /** Desde esta confianza (en puntos básicos) el dorsal queda confirmado. */
    public const int CONFIRMED_BPS = 8000;

    /** Desde esta confianza queda sugerido para revisarlo a mano; por debajo se descarta. */
    public const int SUGGESTED_BPS = 6000;

    /**
     * Sin rango de dorsales, cifras máximas de un dorsal: así no se toman
     * años, horas o teléfonos de los pendones.
     */
    public const int MAX_DIGITS_WITHOUT_RANGE = 6;

    /** Largo de `bib_detections.detected_text`: un texto más largo no se guarda. */
    public const int MAX_DETECTED_TEXT = 30;

    /**
     * @param  iterable<array<string, mixed>>  $textDetections  `TextDetections` de la respuesta de DetectText
     * @param  int|null  $bibDigits  cifras de cada dorsal si se escriben con ceros (1.34): una lectura con menos se descarta
     * @return list<BibReading> un dorsal una sola vez, con su lectura más confiable
     */
    public static function read(iterable $textDetections, ?int $bibMin, ?int $bibMax, ?int $bibDigits = null): array
    {
        $bibs = [];

        foreach ($textDetections as $detection) {
            // Las líneas (LINE) repiten las mismas palabras.
            if (($detection['Type'] ?? null) !== 'WORD') {
                continue;
            }

            $text = trim((string) ($detection['DetectedText'] ?? ''));
            $number = BibNumber::normalize($text);
            $confidence = (int) round((float) ($detection['Confidence'] ?? 0) * 100);

            // El «6» de la pantaloneta o del «2026» no es el dorsal 006,
            // aunque se lea con más confianza: se descarta antes de elegir.
            if ($number === null
                || $confidence < self::SUGGESTED_BPS
                || ! BibNumber::isInRange($number, $bibMin, $bibMax, self::MAX_DIGITS_WITHOUT_RANGE)
                || BibNumber::isShorterThan($text, $bibDigits)) {
                continue;
            }

            if (isset($bibs[$number]) && $bibs[$number]['confidence'] >= $confidence) {
                continue;
            }

            $bibs[$number] = [
                'bib_number' => $number,
                'detected_text' => mb_strlen($text) <= self::MAX_DETECTED_TEXT ? $text : null,
                'confidence' => $confidence,
                'bbox' => BoundingBox::fromRekognition($detection['Geometry']['BoundingBox'] ?? null),
                'status' => self::statusFor($confidence),
            ];
        }

        return array_values($bibs);
    }

    /**
     * El estado que el OCR le da a una lectura por su confianza. La
     * identificación por cara (1.11c) vuelve a él cuando deja de corregirla.
     */
    public static function statusFor(int $confidence): BibDetectionStatus
    {
        return $confidence >= self::CONFIRMED_BPS ? BibDetectionStatus::Confirmed : BibDetectionStatus::Suggested;
    }
}
