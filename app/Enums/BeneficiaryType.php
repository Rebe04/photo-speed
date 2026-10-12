<?php

namespace App\Enums;

/**
 * A quién le toca una parte de la venta en el libro contable
 * (docs/ESPECIFICACION.md §3.2, tarea 1.15).
 */
enum BeneficiaryType: string
{
    case Platform = 'platform';
    case Organizer = 'organizer';
    case Photographer = 'photographer';
}
