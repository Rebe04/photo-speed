<?php

namespace App\Support;

use App\Enums\LedgerEntryStatus;
use App\Models\LedgerEntry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Saldos del libro para el admin (tarea 1.18), por beneficiario: lo
 * pendiente (su evento sigue recibiendo fotos), lo disponible para el
 * próximo corte, lo que está en una liquidación por transferir y lo
 * pagado. A diferencia de PhotoSales::balances (lo que ve el fotógrafo o
 * el organizador), separa lo reservado: el admin necesita saber qué falta
 * por transferir.
 */
final class LedgerBalances
{
    /**
     * Columnas `pending`, `available`, `reserved` y `paid`, para un select
     * sobre `ledger_entries`.
     */
    public static function select(Builder $entries): Builder
    {
        $now = now();
        $paid = LedgerEntryStatus::Paid->value;

        return $entries->selectRaw(
            'coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is null and ledger_entries.available_at > ? then ledger_entries.amount end), 0) as pending,'
            .' coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is null and ledger_entries.available_at <= ? then ledger_entries.amount end), 0) as available,'
            .' coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is not null then ledger_entries.amount end), 0) as reserved,'
            .' coalesce(sum(case when ledger_entries.status = ? then ledger_entries.amount end), 0) as paid',
            [$paid, $now, $paid, $now, $paid, $paid],
        );
    }

    /**
     * Los saldos de un beneficiario.
     *
     * @return array{pending: int, available: int, reserved: int, paid: int}
     */
    public static function of(int $beneficiaryId): array
    {
        $row = self::select(DB::table('ledger_entries')->where('beneficiary_id', $beneficiaryId))->first();

        return self::row($row);
    }

    /**
     * @return array{pending: int, available: int, reserved: int, paid: int}
     */
    public static function row(?object $row): array
    {
        return [
            'pending' => (int) ($row->pending ?? 0),
            'available' => (int) ($row->available ?? 0),
            'reserved' => (int) ($row->reserved ?? 0),
            'paid' => (int) ($row->paid ?? 0),
        ];
    }

    /**
     * Cómo cuenta una parte del libro: pendiente, disponible, en una
     * liquidación preparada o pagada.
     */
    public static function state(LedgerEntry $entry): string
    {
        return match (true) {
            $entry->status === LedgerEntryStatus::Paid => 'paid',
            $entry->payout_id !== null => 'reserved',
            $entry->available_at->isFuture() => 'pending',
            default => 'available',
        };
    }
}
