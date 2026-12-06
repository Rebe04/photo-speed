<?php

namespace App\Support;

use App\Enums\LedgerEntryStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Desde cuándo una parte del libro entra a un corte de liquidación
 * (docs/ESPECIFICACION.md §3.4, tarea 1.42): al cerrar la subida de su
 * evento, o al venderse si ya había cerrado. No hay días de retención: si
 * después hay una devolución, la plataforma decide si la asume.
 *
 * Los saldos (pendiente o disponible) se leen de `available_at`; el corte
 * mira además el cierre de la subida (RunSettlement::payable).
 */
final class LedgerAvailability
{
    public static function at(Event $event, CarbonImmutable $soldAt): CarbonImmutable
    {
        $closesAt = $event->uploadClosesAt();

        return $closesAt === null ? $soldAt : $soldAt->max($closesAt);
    }

    /**
     * Cuando cambia el cierre de la subida: las partes del evento que no
     * están en una liquidación toman la fecha nueva.
     *
     * @return int cuántas partes cambiaron
     */
    public static function sync(Event $event): int
    {
        $closesAt = $event->uploadClosesAt();

        if ($closesAt === null) {
            return 0;
        }

        $now = now();

        return DB::update(<<<'SQL'
            UPDATE ledger_entries SET
                available_at = GREATEST(?::timestamp, COALESCE(orders.paid_at, ledger_entries.created_at)),
                status = CASE WHEN GREATEST(?::timestamp, COALESCE(orders.paid_at, ledger_entries.created_at)) <= ? THEN ? ELSE ? END,
                updated_at = ?
            FROM order_items, orders
            WHERE order_items.id = ledger_entries.order_item_id
                AND orders.id = order_items.order_id
                AND orders.event_id = ?
                AND ledger_entries.payout_id IS NULL
                AND ledger_entries.status <> ?
            SQL, [
            $closesAt,
            $closesAt,
            $now,
            LedgerEntryStatus::Available->value,
            LedgerEntryStatus::Pending->value,
            $now,
            $event->id,
            LedgerEntryStatus::Paid->value,
        ]);
    }
}
