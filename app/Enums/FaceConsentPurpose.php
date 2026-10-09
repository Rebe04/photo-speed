<?php

namespace App\Enums;

/**
 * Para qué se subió un selfie (docs/ESPECIFICACION.md §6).
 *
 * - Search: buscar las fotos de su persona en un evento (1.12b).
 * - Erasure: «borrar mis datos», en todos los eventos (1.11d).
 */
enum FaceConsentPurpose: string
{
    case Search = 'search';
    case Erasure = 'erasure';
}
