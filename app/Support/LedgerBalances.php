<?php

namespace App\Support;

use App\Enums\LedgerEntryStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Saldos del libro para el admin (tarea 1.18), por beneficiario: lo
 * pendiente (en retención), lo disponible para liquidar, lo reservado en un
 * borrador de liquidación y lo pagado. A diferencia de PhotoSales::balances
 * (lo que ve el fotógrafo o el organizador), separa lo reservado: el admin
 * necesita saber qué falta por liquidar.
 *
 * Una parte retenida (held()) cuenta como pendiente aunque haya pasado su
 * fecha: es la comisión del organizador por un paquete que todavía no se
 * reparte (§3.4).
 */
final class LedgerBalances
{
    /**
     * SQL de una parte retenida hasta repartir su paquete (§3.4, 1.18): su
     * ítem todavía tiene la parte de los fotógrafos sin asignar. Si el
     * paquete queda sin fotos, el comprador puede pedir la devolución y el
     * organizador pierde su comisión (1.15b), así que no se le paga antes.
     * Se aplica sobre la tabla `ledger_entries` sin alias.
     *
     * @return literal-string
     */
    public static function held(): string
    {
        return self::HELD;
    }

    /** El SQL de held(); `photographer` es BeneficiaryType::Photographer. */
    private const string HELD = 'exists (select 1 from ledger_entries as pools'
        .' where pools.order_item_id = ledger_entries.order_item_id'
        ." and pools.beneficiary_type = 'photographer'"
        .' and pools.beneficiary_id is null)';

    /**
     * Columnas `pending`, `available`, `reserved` y `paid`, con las
     * devoluciones restando, para un select sobre `ledger_entries`.
     */
    public static function select(Builder $entries): Builder
    {
        $now = now();
        $paid = LedgerEntryStatus::Paid->value;

        $held = self::held();

        return $entries->selectRaw(
            "coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is null and (ledger_entries.available_at > ? or {$held}) then ledger_entries.amount end), 0) as pending,"
            ." coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is null and ledger_entries.available_at <= ? and not {$held} then ledger_entries.amount end), 0) as available,"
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
}
