<?php

namespace App\Actions\Sales;

use App\Actions\Packages\SettleEmptyPackages;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Lo que `sales:settle` hace cada rato (docs/ESPECIFICACION.md §3.3, tarea
 * 1.15):
 *
 * - Las órdenes pagadas que no tienen sus derechos, porque el job de
 *   OrderPaid se perdió (RecordSale).
 * - Los paquetes de los eventos que ya cerraron la subida y terminaron de
 *   procesar sus fotos (SettlePackage).
 * - Los paquetes que quedaron sin fotos: los que encontraron sus fotos y los
 *   que pasaron el plazo (SettleEmptyPackages, 1.15b).
 */
class SettleSales
{
    /** Minutos que se le dan al job de OrderPaid antes de hacerlo aquí. */
    public const int RECORD_AFTER_MINUTES = 10;

    public function __construct(
        private RecordSale $record,
        private SettlePackage $settle,
        private SettleEmptyPackages $empty,
    ) {}

    /**
     * @return array{orders: int, packages: int, identified: int, expired: int}
     */
    public function handle(): array
    {
        $orders = 0;

        Order::query()
            ->where('status', OrderStatus::Paid)
            ->where('paid_at', '<=', now()->subMinutes(self::RECORD_AFTER_MINUTES))
            ->whereHas('items', fn (Builder $items) => $items->whereDoesntHave('entitlement'))
            ->eachById(function (Order $order) use (&$orders): void {
                $this->attempt(fn () => $this->record->handle($order)) && $orders++;
            });

        $packages = 0;
        /** @var array<int, bool> $ready */
        $ready = [];

        OrderItem::query()
            ->where('type', OrderItemType::Package)
            ->whereNull('settled_at')
            ->whereHas('entitlement')
            ->whereHas('order', fn (Builder $order) => $order
                ->where('status', OrderStatus::Paid)
                ->whereHas('event.rules', fn (Builder $rules) => $rules->where('upload_deadline', '<', now())))
            ->with('order:id,event_id')
            ->eachById(function (OrderItem $item) use (&$packages, &$ready): void {
                $eventId = $item->order->event_id;
                $ready[$eventId] ??= $this->settle->eventReady(Event::query()->with('rules')->findOrFail($eventId));

                if ($ready[$eventId]) {
                    $this->attempt(fn () => $this->settle->handle($item)) && $packages++;
                }
            });

        return ['orders' => $orders, 'packages' => $packages, ...$this->empty->handle()];
    }

    /**
     * Una que falla no detiene las demás.
     */
    private function attempt(callable $work): bool
    {
        try {
            $work();

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
