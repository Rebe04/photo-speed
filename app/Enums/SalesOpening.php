<?php

namespace App\Enums;

/**
 * Cuándo abren las ventas de un evento (§3.1, tarea 1.33).
 *
 * - Immediate: cada foto se vende apenas está lista, como siempre.
 * - Scheduled: a la fecha y hora que fijó el organizador (`sales_start_at`).
 * - Manual: cuando el organizador o el admin toca «Abrir ventas».
 *
 * Abrir no cierra la subida, y no se puede deshacer.
 */
enum SalesOpening: string
{
    case Immediate = 'immediate';
    case Scheduled = 'scheduled';
    case Manual = 'manual';
}
