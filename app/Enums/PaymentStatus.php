<?php

namespace App\Enums;

/**
 * Estado de un intento de pago (docs/ESPECIFICACION.md §9, tarea 1.14). Lo
 * dice la pasarela, por su aviso firmado o consultada desde el servidor.
 * `expired` lo pone la conciliación: el comprador nunca pagó en la pasarela.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Voided = 'voided';
    case Error = 'error';
    case Expired = 'expired';
}
