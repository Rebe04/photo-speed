<?php

namespace App\Support;

/**
 * Forma única de un número de dorsal, para que la lectura del OCR, la
 * identificación del admin (1.11) y la búsqueda del competidor (1.12)
 * coincidan: solo dígitos y sin ceros a la izquierda («0042» es «42»).
 */
class BibNumber
{
    /** Dígitos que caben en la columna `bib_detections.bib_number`. */
    public const int MAX_LENGTH = 10;

    /**
     * El dorsal normalizado, o null si el texto no es un número (con
     * puntuación a las orillas, como «#123» o «123.»).
     */
    public static function normalize(string $text): ?string
    {
        if (preg_match('/^[^\p{L}\p{N}]*([0-9]+)[^\p{L}\p{N}]*$/u', trim($text), $matches) !== 1) {
            return null;
        }

        $number = ltrim($matches[1], '0');
        $number = $number === '' ? '0' : $number;

        return strlen($number) <= self::MAX_LENGTH ? $number : null;
    }

    /**
     * Si un dorsal normalizado cabe en el rango del evento. Sin rango
     * (`bib_min` y `bib_max` vacíos) se acepta cualquiera de hasta
     * $maxDigitsWithoutRange cifras.
     */
    public static function isInRange(string $number, ?int $min, ?int $max, int $maxDigitsWithoutRange): bool
    {
        if ($min === null || $max === null) {
            return strlen($number) <= $maxDigitsWithoutRange;
        }

        // Normalizado tiene a lo sumo MAX_LENGTH cifras: cabe en un int.
        $value = (int) $number;

        return $value >= $min && $value <= $max;
    }
}
