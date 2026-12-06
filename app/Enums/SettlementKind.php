<?php

namespace App\Enums;

/**
 * Cómo se hizo un corte de liquidación (docs/ESPECIFICACION.md §3.4, tarea
 * 1.42): el automático del 15 y del último día del mes, «Liquidar ahora»
 * para todos los eventos o «Liquidar ahora» de un evento.
 */
enum SettlementKind: string
{
    case Scheduled = 'scheduled';
    case All = 'all';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Corte automático',
            self::All => 'Liquidar ahora (todos los eventos)',
            self::Event => 'Liquidar ahora (un evento)',
        };
    }
}
