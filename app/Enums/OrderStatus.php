<?php

namespace App\Enums;

/**
 * Estado de una orden (docs/ESPECIFICACION.md §7). Nace `pending` (1.13) y
 * solo la pasarela la marca pagada (1.14). Sin pagar, vence a las
 * `photospeed.order_expiry_hours`; si la pasarela aprueba un pago después,
 * igual queda pagada, porque el dinero ya se cobró.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case Expired = 'expired';
}
