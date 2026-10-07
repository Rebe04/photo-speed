<?php

namespace App\Support;

use Imagick;

/**
 * Hash perceptual (pHash por DCT) de 64 bits, en 16 caracteres hexadecimales.
 * Dos fotos que se ven iguales dan hashes a pocos bits de distancia aunque
 * se hayan reescalado o recomprimido.
 */
class PerceptualHash
{
    private const int SIZE = 32;

    private const int LOW = 8;

    public static function of(Imagick $image): string
    {
        $small = clone $image;
        $small->transformImageColorspace(Imagick::COLORSPACE_GRAY);
        $small->resizeImage(self::SIZE, self::SIZE, Imagick::FILTER_TRIANGLE, 1);
        $pixels = $small->exportImagePixels(0, 0, self::SIZE, self::SIZE, 'I', Imagick::PIXEL_CHAR);
        $small->clear();

        // Solo hacen falta las 8×8 frecuencias más bajas de la DCT 2D, que
        // es separable: primero por filas y luego por columnas.
        $cosines = [];

        for ($k = 0; $k < self::LOW; $k++) {
            for ($n = 0; $n < self::SIZE; $n++) {
                $cosines[$k][$n] = cos((2 * $n + 1) * $k * M_PI / (2 * self::SIZE));
            }
        }

        $rows = [];

        for ($y = 0; $y < self::SIZE; $y++) {
            for ($u = 0; $u < self::LOW; $u++) {
                $sum = 0.0;

                for ($x = 0; $x < self::SIZE; $x++) {
                    $sum += $pixels[$y * self::SIZE + $x] * $cosines[$u][$x];
                }

                $rows[$y][$u] = $sum;
            }
        }

        $coefficients = [];

        for ($v = 0; $v < self::LOW; $v++) {
            for ($u = 0; $u < self::LOW; $u++) {
                $sum = 0.0;

                for ($y = 0; $y < self::SIZE; $y++) {
                    $sum += $rows[$y][$u] * $cosines[$v][$y];
                }

                $coefficients[] = $sum;
            }
        }

        // La mediana sin el término constante (el brillo medio), que la sesgaría.
        $ac = array_slice($coefficients, 1);
        sort($ac);
        $median = ($ac[31] + $ac[32]) / 2;

        $hex = '';

        foreach (array_chunk($coefficients, 4) as $nibble) {
            $value = 0;

            foreach ($nibble as $coefficient) {
                $value = ($value << 1) | ($coefficient > $median ? 1 : 0);
            }

            $hex .= dechex($value);
        }

        return $hex;
    }

    /**
     * Bits distintos entre dos hashes.
     */
    public static function distance(string $a, string $b): int
    {
        $distance = 0;

        foreach (str_split($a) as $index => $char) {
            $distance += substr_count(decbin(hexdec($char) ^ hexdec($b[$index] ?? '0')), '1');
        }

        return $distance;
    }
}
