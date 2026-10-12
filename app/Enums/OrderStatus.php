<?php

namespace App\Enums;

/**
 * Estado de una orden (docs/ESPECIFICACION.md §7). Nace `pending` (1.13) y
 * solo el webhook de la pasarela la marca pagada o fallida (1.14).
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';
}
