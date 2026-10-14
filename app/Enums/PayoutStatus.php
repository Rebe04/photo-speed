<?php

namespace App\Enums;

/**
 * Estado de una liquidación (docs/ESPECIFICACION.md §3.4, tarea 1.18). El
 * borrador fija el monto y las partes mientras el admin hace la
 * transferencia; al registrar la referencia queda pagada.
 */
enum PayoutStatus: string
{
    case Draft = 'draft';
    case Paid = 'paid';
}
