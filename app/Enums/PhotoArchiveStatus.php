<?php

namespace App\Enums;

/**
 * Estado del ZIP con las fotos compradas en un evento (tarea 2.11).
 */
enum PhotoArchiveStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
}
