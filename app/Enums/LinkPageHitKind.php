<?php

namespace App\Enums;

/**
 * Lo que cuentan las estadísticas de la página de enlaces (1.31).
 */
enum LinkPageHitKind: string
{
    /** Alguien abrió /qr, el QR de los pendones. */
    case Scan = 'scan';

    /** Alguien abrió /enlaces directamente (la bio de las redes), no desde /qr. */
    case Visit = 'visit';

    /** Alguien tocó una fila de la página: un enlace o un evento. */
    case Click = 'click';
}
