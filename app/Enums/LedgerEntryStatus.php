<?php

namespace App\Enums;

/**
 * Estado de una parte de la venta en el libro contable
 * (docs/ESPECIFICACION.md §3.4). Pasa de `pending` a `available` cuando
 * cierra la subida de su evento (`available_at`, 1.42), y a `paid` cuando el
 * admin registra la transferencia de su liquidación (1.18).
 */
enum LedgerEntryStatus: string
{
    case Pending = 'pending';
    case Available = 'available';
    case Paid = 'paid';
}
