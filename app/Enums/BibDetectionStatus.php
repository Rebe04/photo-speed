<?php

namespace App\Enums;

/**
 * Estado del dorsal de una foto (docs/ESPECIFICACION.md §5).
 *
 * - Confirmed: la foto aparece al buscar ese dorsal. El OCR lo deja así con
 *   confianza de 80 % o más.
 * - Suggested: lectura dudosa (60 % a 80 %); espera la revisión del
 *   organizador o el admin (1.11) y no aparece en la búsqueda.
 * - Rejected: el organizador o el admin la descartó (1.11).
 */
enum BibDetectionStatus: string
{
    case Confirmed = 'confirmed';
    case Suggested = 'suggested';
    case Rejected = 'rejected';
}
