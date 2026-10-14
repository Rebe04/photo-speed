<?php

namespace App\Support;

use App\Enums\BeneficiaryType;
use App\Enums\OrderStatus;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las cifras de ventas de cada evento para el admin (tarea 1.18b): sus
 * órdenes pagadas, lo cobrado, la comisión de la pasarela y las partes del
 * libro (plataforma, organizador, fotógrafos y paquetes sin repartir), como
 * el cuadre de Finanzas, más los pagos repetidos de sus órdenes que falta
 * devolver.
 */
final class EventSales
{
    /**
     * Las cifras como subconsultas por `event_id`, unidas a `events`. Solo
     * salen los eventos con alguna orden pagada.
     *
     * @param  EloquentBuilder<Event>  $events
     */
    public static function join(EloquentBuilder $events): void
    {
        $events
            ->joinSub(self::orders(), 'sales', 'sales.event_id', '=', 'events.id')
            ->leftJoinSub(self::parts(), 'parts', 'parts.event_id', '=', 'events.id')
            ->leftJoinSub(self::refunds(), 'refunds', 'refunds.event_id', '=', 'events.id')
            ->addSelect([
                'sales.orders', 'sales.collected', 'sales.gateway', 'sales.last_paid_at',
                // `organizer_share`: `organizer` taparía la relación del evento.
                'parts.platform', 'parts.organizer_share', 'parts.photographers', 'parts.unassigned',
                'refunds.pending_refunds',
            ]);
    }

    /**
     * @return array{orders: int, collected: int, gateway: int, platform: int, organizer: int, photographers: int, unassigned: int, pendingRefunds: int}
     */
    public static function row(object $row): array
    {
        return [
            'orders' => (int) ($row->orders ?? 0),
            'collected' => (int) ($row->collected ?? 0),
            'gateway' => (int) ($row->gateway ?? 0),
            'platform' => (int) ($row->platform ?? 0),
            'organizer' => (int) ($row->organizer_share ?? 0),
            'photographers' => (int) ($row->photographers ?? 0),
            'unassigned' => (int) ($row->unassigned ?? 0),
            'pendingRefunds' => (int) ($row->pending_refunds ?? 0),
        ];
    }

    private static function orders(): Builder
    {
        return DB::table('orders')
            ->where('status', OrderStatus::Paid->value)
            ->groupBy('event_id')
            ->select('event_id')
            ->selectRaw('count(*) as orders, sum(subtotal) as collected, coalesce(sum(gateway_fee), 0) as gateway, max(paid_at) as last_paid_at');
    }

    private static function parts(): Builder
    {
        return DB::table('ledger_entries')
            ->join('order_items', 'order_items.id', '=', 'ledger_entries.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->groupBy('orders.event_id')
            ->select('orders.event_id')
            ->selectRaw(
                'coalesce(sum(case when beneficiary_type = ? then amount end), 0) as platform,'
                .' coalesce(sum(case when beneficiary_type = ? then amount end), 0) as organizer_share,'
                .' coalesce(sum(case when beneficiary_type = ? and beneficiary_id is not null then amount end), 0) as photographers,'
                .' coalesce(sum(case when beneficiary_type = ? and beneficiary_id is null then amount end), 0) as unassigned',
                [BeneficiaryType::Platform->value, BeneficiaryType::Organizer->value, BeneficiaryType::Photographer->value, BeneficiaryType::Photographer->value],
            );
    }

    private static function refunds(): Builder
    {
        return DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->whereNotNull('payments.refund_due_at')
            ->whereNull('payments.refunded_at')
            // Solo los de órdenes pagadas, las que se ven en Ventas. Los de
            // una orden cobrada por otro monto están en Devoluciones.
            ->where('orders.status', OrderStatus::Paid->value)
            ->groupBy('orders.event_id')
            ->select('orders.event_id')
            ->selectRaw('count(*) as pending_refunds');
    }
}
