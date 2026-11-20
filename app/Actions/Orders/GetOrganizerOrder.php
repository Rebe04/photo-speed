<?php

namespace App\Actions\Orders;

use App\Actions\Purchases\GetPurchase;
use App\Models\Order;
use App\Models\Photo;

/**
 * Props de resources/js/pages/organizer/events/order.tsx (tarea 1.30): la
 * orden pagada que el organizador abrió con su número y el correo del
 * comprador, con las fotos que puede entregarle. Nada del comprador ni de
 * lo que pagó (§12, decisión 22): él ya sabe quién es, porque le escribió.
 */
class GetOrganizerOrder
{
    public function __construct(private GetPurchase $purchase) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Order $order): array
    {
        $event = $order->event;
        $entitlements = $order->entitlements()->get();

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'usesBibs' => $event->uses_bibs,
                // Patrocinado: sin cupones (§3.6, 1.28).
                'sponsored' => $event->sponsored,
            ],
            'order' => [
                'id' => $order->id,
                'paidAt' => $order->paid_at?->toIso8601String(),
            ],
            'delivery' => [
                // Mientras la cola crea sus derechos (RecordSale), la orden espera.
                'ready' => $entitlements->count() === $order->items()->count(),
                ...$this->purchase->handle(
                    $entitlements,
                    fn (Photo $photo): string => route('organizer.events.orders.photos.download', [$event, $order, $photo]),
                ),
            ],
        ];
    }
}
