<?php

namespace App\Enums;

/**
 * De dónde salió un paquete de fotos patrocinado (§3.6, 1.28b): lo dio el
 * superadmin, o lo compró el organizador en línea o con una transferencia.
 */
enum SponsorPackageSource: string
{
    case Admin = 'admin';
    case Online = 'online';
    case Transfer = 'transfer';
}
