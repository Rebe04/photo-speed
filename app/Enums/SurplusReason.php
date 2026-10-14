<?php

namespace App\Enums;

/**
 * Por qué un pago aprobado no pagó su orden y hay que devolverlo a mano
 * (docs/ESPECIFICACION.md §9, tarea 1.18b).
 */
enum SurplusReason: string
{
    /** La orden ya estaba pagada: otra pestaña, otro intento. */
    case Duplicate = 'duplicate';

    /** La pasarela cobró otro monto u otra moneda que el total de la orden. */
    case Amount = 'amount';
}
