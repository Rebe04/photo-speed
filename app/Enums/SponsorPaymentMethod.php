<?php

namespace App\Enums;

/**
 * Cómo se pagó un paquete de fotos patrocinado (§3.6, 1.28 y 1.28b). El
 * superadmin registra los que se pagaron por fuera, o los que acordó con el
 * organizador sin pago; el organizador paga en línea o con una transferencia.
 */
enum SponsorPaymentMethod: string
{
    case Transfer = 'transfer';
    case Nequi = 'nequi';
    case Cash = 'cash';
    case Online = 'online';
    case Agreed = 'agreed';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => 'Transferencia',
            self::Nequi => 'Nequi',
            self::Cash => 'Efectivo',
            self::Online => 'En línea',
            self::Agreed => 'Acordado con el organizador',
        };
    }

    /**
     * Los que registra el superadmin en Admin → Patrocinados.
     *
     * @return list<self>
     */
    public static function admin(): array
    {
        return [self::Transfer, self::Nequi, self::Cash, self::Agreed];
    }
}
