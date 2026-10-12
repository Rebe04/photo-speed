<?php

namespace App\Enums;

/**
 * Estado de una parte de la venta en el libro contable
 * (docs/ESPECIFICACION.md §3.4). Pasa de `pending` a `available` a los días
 * de retención del pago (`available_at`), y a `paid` cuando el admin la
 * liquida (1.18).
 */
enum LedgerEntryStatus: string
{
    case Pending = 'pending';
    case Available = 'available';
    case Paid = 'paid';
}
