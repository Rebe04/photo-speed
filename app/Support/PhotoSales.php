<?php

namespace App\Support;

use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las ventas de las fotos de los fotógrafos, para sus paneles y el del
 * organizador (docs/ESPECIFICACION.md §8, tarea 1.17).
 *
 * Una foto se vende una vez por cada foto suelta pagada y una vez por cada
 * paquete en cuyo reparto entra (`package_snapshots`): si el fotógrafo
 * aportó 10 fotos a un paquete, son 10 fotos vendidas. Un paquete sin
 * repartir todavía no tiene fotos, así que no cuenta hasta el cierre de la
 * subida (§3.3), y una orden que ya no esté pagada no cuenta nunca.
 *
 * La venta es del momento en que el fotógrafo recibe su parte: el pago de
 * una foto suelta o el reparto de un paquete.
 */
final class PhotoSales
{
    /**
     * Una fila por foto vendida: `photographer_id`, `photo_id`, `event_id`,
     * `order_item_id`, `type` y `sold_at`.
     */
    public static function query(): Builder
    {
        // Una foto suelta pagada tiene su derecho desde que se registra la venta (RecordSale).
        $photos = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('entitlements', 'entitlements.order_item_id', '=', 'order_items.id')
            ->join('photos', 'photos.id', '=', 'order_items.photo_id')
            ->where('orders.status', OrderStatus::Paid->value)
            ->where('order_items.type', OrderItemType::Photo->value)
            ->select([
                'photos.photographer_id',
                'photos.id as photo_id',
                'photos.event_id',
                'order_items.id as order_item_id',
                'order_items.type',
                'entitlements.created_at as sold_at',
            ]);

        $packages = DB::table('package_snapshots')
            ->join('photos', 'photos.id', '=', 'package_snapshots.photo_id')
            ->join('order_items', 'order_items.id', '=', 'package_snapshots.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', OrderStatus::Paid->value)
            ->select([
                'package_snapshots.photographer_id',
                'package_snapshots.photo_id',
                'photos.event_id',
                'order_items.id as order_item_id',
                'order_items.type',
                'package_snapshots.created_at as sold_at',
            ]);

        return DB::query()->fromSub($photos->unionAll($packages), 'sales');
    }

    /**
     * Si el evento tiene paquetes pagados que todavía no se reparten entre
     * sus fotógrafos: hasta entonces no cuentan en sus cifras (§3.3).
     */
    public static function packagesPending(int $eventId): bool
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('entitlements', 'entitlements.order_item_id', '=', 'order_items.id')
            ->where('orders.event_id', $eventId)
            ->where('orders.status', OrderStatus::Paid->value)
            ->where('order_items.type', OrderItemType::Package->value)
            ->whereNull('order_items.settled_at')
            ->exists();
    }

    /**
     * Las partes del libro de un beneficiario, con el evento de su orden.
     */
    public static function ledger(BeneficiaryType $type, ?int $beneficiaryId = null): Builder
    {
        return DB::table('ledger_entries')
            ->join('order_items', 'order_items.id', '=', 'ledger_entries.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('ledger_entries.beneficiary_type', $type->value)
            ->when(
                $beneficiaryId === null,
                fn (Builder $entries) => $entries->whereNotNull('ledger_entries.beneficiary_id'),
                fn (Builder $entries) => $entries->where('ledger_entries.beneficiary_id', $beneficiaryId),
            );
    }

    /**
     * Lo de esas partes que está pendiente, disponible, en liquidación y
     * pagado (§3.4). Una parte queda disponible al llegar su fecha
     * (`available_at`), aunque su estado lo cambie después `ledger:release`
     * (1.18). En liquidación: ya entró a un corte y falta la transferencia
     * (1.43).
     *
     * @return array{pending: int, available: int, settling: int, paid: int}
     */
    public static function balances(Builder $entries): array
    {
        $now = now();
        $paid = LedgerEntryStatus::Paid->value;
        $available = LedgerEntryStatus::Available->value;

        $row = (clone $entries)->selectRaw(
            'coalesce(sum(case when ledger_entries.status = ? then ledger_entries.amount end), 0) as paid,'
            .' coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is not null then ledger_entries.amount end), 0) as settling,'
            .' coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is null and (ledger_entries.status = ? or ledger_entries.available_at <= ?) then ledger_entries.amount end), 0) as available,'
            .' coalesce(sum(case when ledger_entries.status <> ? and ledger_entries.payout_id is null and ledger_entries.status <> ? and ledger_entries.available_at > ? then ledger_entries.amount end), 0) as pending',
            [$paid, $paid, $paid, $available, $now, $paid, $available, $now],
        )->first();

        return [
            'pending' => (int) ($row->pending ?? 0),
            'available' => (int) ($row->available ?? 0),
            'settling' => (int) ($row->settling ?? 0),
            'paid' => (int) ($row->paid ?? 0),
        ];
    }

    /**
     * Hasta cuándo llega lo que está en liquidación: 5 días hábiles después
     * del corte más reciente que lo tomó (§3.4, 1.43). null sin nada en
     * liquidación.
     */
    public static function settlingBy(Builder $entries): ?string
    {
        $cut = (clone $entries)
            ->join('payouts', 'payouts.id', '=', 'ledger_entries.payout_id')
            ->where('ledger_entries.status', '<>', LedgerEntryStatus::Paid->value)
            ->max('payouts.created_at');

        return $cut === null
            ? null
            : BusinessDays::add(CarbonImmutable::parse((string) $cut), 5)->toDateString();
    }
}
