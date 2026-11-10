<?php

namespace App\Enums;

/**
 * Bloque del inicio que muestra una foto del gestor de contenidos (1.24).
 */
enum HomeSection: string
{
    case Hero = 'hero';
    case How = 'how';
    case Moment = 'moment';

    /**
     * Proporción (ancho / alto) del recorte, o null si cada foto conserva la
     * suya (el mosaico de «Instantes»). Son las de sus marcos en
     * resources/js/components/marketing: el hero se ve completo en 2:3 en
     * escritorio y en 4:5 en el celular, que le quita un poco arriba y abajo
     * desde el centro (docs/BRAND.md, «Hero de la página de inicio»).
     */
    public function aspect(): ?float
    {
        return match ($this) {
            self::Hero => 2 / 3,
            self::How => 1.0,
            self::Moment => null,
        };
    }

    /**
     * El hero y «Así de rápido» tienen una sola foto: una nueva reemplaza a
     * la anterior cuando queda lista.
     */
    public function isSingle(): bool
    {
        return $this !== self::Moment;
    }
}
