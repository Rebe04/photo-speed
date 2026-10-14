<?php

namespace App\Enums;

/**
 * Por qué hay que devolver a mano un pago aprobado (docs/ESPECIFICACION.md
 * §9): no pagó su orden (tarea 1.18b), o la pagó y el comprador la deshizo
 * (retracto, tarea 1.19c).
 */
enum SurplusReason: string
{
    /** La orden ya estaba pagada: otra pestaña, otro intento. */
    case Duplicate = 'duplicate';

    /** La pasarela cobró otro monto u otra moneda que el total de la orden. */
    case Amount = 'amount';

    /** Pagó su orden y el comprador la deshizo en el plazo del retracto. */
    case Withdrawal = 'withdrawal';
}
