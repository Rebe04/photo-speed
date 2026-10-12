<?php

namespace App\Enums;

/**
 * Cómo se resolvió un paquete que quedó sin fotos al cerrar la subida
 * (docs/ESPECIFICACION.md §3.3, tarea 1.15b). Mientras no se resuelve, el
 * derecho no tiene resolución y la parte de los fotógrafos sigue sin
 * asignar.
 */
enum PackageResolution: string
{
    /** Aparecieron fotos de su dorsal o de su persona después del reparto. */
    case Identified = 'identified';

    /** El comprador confirmó la persona que encontró su selfie. */
    case Selfie = 'selfie';

    /** El comprador eligió hasta 20 fotos sin identificar. */
    case Photos = 'photos';

    /** El comprador pidió la devolución: lo pagado menos la comisión de la plataforma. */
    case Refund = 'refund';

    /** Pasó el plazo sin resolverlo: la parte de los fotógrafos va a la plataforma. */
    case Expired = 'expired';
}
