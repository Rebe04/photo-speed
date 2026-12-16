<?php

namespace App\Enums;

/**
 * Cómo se descargó una foto comprada (PhotoDownloadEvent): suelta o en el
 * ZIP, por el comprador, o la bajó el admin o el organizador para
 * entregársela por otro medio (1.30).
 */
enum DownloadSource: string
{
    case Photo = 'photo';
    case Archive = 'archive';
    case Staff = 'staff';
}
