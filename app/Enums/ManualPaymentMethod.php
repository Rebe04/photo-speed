<?php

namespace App\Enums;

/**
 * Cómo le pagó el comprador al superadmin una orden manual
 * (PlaceManualOrder): fuera de la pasarela.
 */
enum ManualPaymentMethod: string
{
    case Transfer = 'transfer';
    case Nequi = 'nequi';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => 'Transferencia',
            self::Nequi => 'Nequi',
            self::Cash => 'Efectivo',
        };
    }
}
