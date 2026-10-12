<?php

namespace App\Support;

/**
 * Pesos colombianos enteros (sin decimales), para mostrarlos.
 */
final class Money
{
    /**
     * «$10.000», «$1.500».
     */
    public static function format(int $pesos): string
    {
        return '$'.number_format($pesos, 0, ',', '.');
    }
}
