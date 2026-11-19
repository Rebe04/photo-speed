<?php

namespace App\Enums;

/**
 * Quién pone el descuento de un cupón (docs/ESPECIFICACION.md §3.5, 1.27):
 *
 * - `Platform`: la plataforma. Fotógrafos y organizador cobran como a precio
 *   completo; la parte de la plataforma puede quedar en negativo. También el
 *   cupón gratis (100 %).
 * - `Shared`: el compartido especial, acordado por fuera con los fotógrafos.
 *   El reparto de siempre (§3.2) sobre el precio con descuento: cada parte
 *   pone en proporción a lo que gana. Hasta el 99 %.
 */
enum CouponFunding: string
{
    case Platform = 'platform';
    case Shared = 'shared';

    public function label(): string
    {
        return match ($this) {
            self::Platform => 'De la plataforma',
            self::Shared => 'Compartido especial',
        };
    }
}
