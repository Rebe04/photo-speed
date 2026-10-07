<?php

namespace App\Support;

/**
 * Porcentajes guardados en puntos básicos (1250 = 12,5%), para mostrarlos.
 */
final class Percent
{
    /**
     * «12,5%», «8%», «12,25%».
     */
    public static function format(int $bps): string
    {
        $value = rtrim(rtrim(number_format($bps / 100, 2, ',', '.'), '0'), ',');

        return "{$value}%";
    }
}
