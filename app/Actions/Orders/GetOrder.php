<?php

namespace App\Actions\Orders;

use App\Actions\PublicEvents\GetPublicEvent;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\OrderLine;

/**
 * La página de la orden (1.13, resources/js/pages/public/orders/show.tsx):
 * lo que se compró, con el precio que quedó fijo al crearla.
 */
class GetOrder
{
    public function __construct(private readonly GetPublicEvent $publicEvent) {}

    /**
     * @return array{event: array<string, mixed>, order: array<string, mixed>}
     */
    public function handle(Order $order): array
    {
        $order->load(['event', 'items.photo.photographer.photographerProfile']);

        return [
            'event' => $this->publicEvent->summary($order->event),
            'order' => [
                'id' => $order->id,
                'status' => $order->status->value,
                'subtotal' => $order->subtotal,
                'buyerEmail' => $order->buyer_email,
                'createdAt' => $order->created_at?->toIso8601String(),
                'lines' => array_values($order->items->map(fn (OrderItem $item): array => OrderLine::fromItem($item, $order->event))->all()),
            ],
        ];
    }
}
