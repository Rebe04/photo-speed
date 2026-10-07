<?php

namespace App\Enums;

/**
 * Estado de la última portada subida (ProcessEventCover). Mientras una nueva
 * se procesa, el evento conserva la anterior.
 */
enum CoverStatus: string
{
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
