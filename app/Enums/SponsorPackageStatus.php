<?php

namespace App\Enums;

/**
 * Estado de un paquete de fotos de un evento patrocinado
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b). Solo un paquete aprobado
 * cuenta para el cupo.
 *
 * - AwaitingPayment: el organizador lo pidió en línea y todavía no paga.
 * - InReview: subió el comprobante de la transferencia; lo revisa el superadmin.
 * - Approved: pagado o dado por el superadmin.
 * - Rejected: el superadmin rechazó el comprobante.
 * - Expired: nunca se pagó en línea; vence como una orden.
 */
enum SponsorPackageStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Esperando pago',
            self::InReview => 'En revisión',
            self::Approved => 'Aprobado',
            self::Rejected => 'Rechazado',
            self::Expired => 'Vencido',
        };
    }
}
