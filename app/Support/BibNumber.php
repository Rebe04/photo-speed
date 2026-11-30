<?php

namespace App\Support;

/**
 * Forma única de un número de dorsal, para que la lectura del OCR, la
 * identificación a mano (1.11) y la búsqueda del competidor (1.12)
 * coincidan: solo dígitos y sin ceros a la izquierda («0042» es «42»). Si
 * el evento escribe sus dorsales con ceros (1.34), el OCR guarda además lo
 * que leyó, para descartar los números con menos cifras.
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
        $digits = self::digits($text);

        if ($digits === null) {
            return null;
        }

        $number = ltrim($digits, '0');
        $number = $number === '' ? '0' : $number;

        return strlen($number) <= self::MAX_LENGTH ? $number : null;
    }

    /**
     * Las cifras del texto tal como se escribieron, con sus ceros («#006.»
     * es «006»), o null si no es un número.
     */
    public static function digits(string $text): ?string
    {
        if (preg_match('/^[^\p{L}\p{N}]*([0-9]+)[^\p{L}\p{N}]*$/u', trim($text), $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Cifras de cada dorsal según cómo se escribió el primero en las reglas
     * (1.34): «0001» son 4. Sin ceros a la izquierda («1», «0»), null.
     */
    public static function widthOf(string $typedMin): ?int
    {
        $typedMin = trim($typedMin);

        return strlen($typedMin) > 1 && str_starts_with($typedMin, '0') ? strlen($typedMin) : null;
    }

    /**
     * El dorsal como se escribe en el evento: 6 con 3 cifras es «006».
     */
    public static function pad(int $number, ?int $digits): string
    {
        return str_pad((string) $number, $digits ?? 0, '0', STR_PAD_LEFT);
    }

    /**
     * Si una lectura del OCR tiene menos cifras, contando sus ceros, que los
     * dorsales del evento (1.34): con 3 cifras, el «6» de la pantaloneta no
     * es el 006. Sin cifras fijas, o sin el texto leído, nunca.
     */
    public static function isShorterThan(?string $detectedText, ?int $digits): bool
    {
        if ($digits === null || $detectedText === null) {
            return false;
        }

        $read = self::digits($detectedText);

        return $read !== null && strlen($read) < $digits;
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
