<?php

namespace App\Support;

/**
 * Une un dorsal leído a la cara que tiene encima (docs/ESPECIFICACION.md
 * §5.1): en la misma vertical y a distancia de torso, porque el dorsal va en
 * el pecho o la cintura. Así una foto con varias personas da a cada una su
 * número. Los márgenes se miden en tamaños de la cara, para que valgan igual
 * de cerca que de lejos; se calibran en la 1.11c.
 *
 * @phpstan-import-type Box from BoundingBox
 */
class BibFaceMatcher
{
    /** Hasta cuántos anchos de cara puede correrse el dorsal hacia un lado. */
    public const float MAX_SIDE_FACE_WIDTHS = 1.5;

    /** Hasta cuántas alturas de cara bajo la barbilla puede estar el dorsal (la cintura). */
    public const float MAX_BELOW_FACE_HEIGHTS = 6.0;

    /**
     * La cara del dorsal: entre las que lo tienen debajo, la más alineada con
     * él en la vertical.
     *
     * @template TKey of array-key
     *
     * @param  Box  $bib
     * @param  array<TKey, Box>  $faces
     * @return TKey|null
     */
    public static function faceFor(array $bib, array $faces): int|string|null
    {
        $bibX = $bib['left'] + $bib['width'] / 2;
        $bibY = $bib['top'] + $bib['height'] / 2;
        $best = null;
        $bestOffset = INF;

        foreach ($faces as $key => $face) {
            if ($face['width'] <= 0 || $face['height'] <= 0) {
                continue;
            }

            $side = abs($bibX - ($face['left'] + $face['width'] / 2)) / $face['width'];
            $below = ($bibY - ($face['top'] + $face['height'])) / $face['height'];

            if ($side > self::MAX_SIDE_FACE_WIDTHS || $below < 0 || $below > self::MAX_BELOW_FACE_HEIGHTS) {
                continue;
            }

            if ($side < $bestOffset) {
                $best = $key;
                $bestOffset = $side;
            }
        }

        return $best;
    }
}
