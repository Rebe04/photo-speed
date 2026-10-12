<?php

namespace App\Actions\Orders;

use App\Actions\PublicEvents\GetPublicEvent;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Support\OrderLine;

/**
 * La página de la orden (1.13, resources/js/pages/public/orders/show.tsx):
 * lo que se compró, con el precio que quedó fijo al crearla, y su pago
 * (1.14): si se puede pagar, si el banco lo está aprobando y cómo terminó el
 * último intento.
 */
class GetOrder
{
    public function __construct(private readonly GetPublicEvent $publicEvent) {}

    /**
     * @return array{event: array<string, mixed>, order: array<string, mixed>}
     */
    public function handle(Order $order): array
    {
        $order->load(['event', 'items.photo.photographer.photographerProfile', 'latestPayment']);
        $payment = $order->latestPayment;
        $inProgress = $payment?->isInProgress() ?? false;
        // Se cobró y la orden no quedó pagada (otro monto): no se cobra otra vez.
        $chargedUnpaid = $order->status !== OrderStatus::Paid
            && $order->payments()->where('status', PaymentStatus::Approved)->exists();

        return [
            'event' => $this->publicEvent->summary($order->event),
            'order' => [
                'id' => $order->id,
                'status' => $order->status->value,
                'subtotal' => $order->subtotal,
                'buyerEmail' => $order->buyer_email,
                'createdAt' => $order->created_at?->toIso8601String(),
                'expiresAt' => $order->expiresAt()->toIso8601String(),
                'canPay' => $order->canBePaid() && ! $inProgress && ! $chargedUnpaid,
                'chargedUnpaid' => $chargedUnpaid,
                'paymentInProgress' => $inProgress && $order->status !== OrderStatus::Paid,
                'lastPayment' => $payment === null ? null : [
                    'status' => $payment->status->value,
                    'method' => $payment->method,
                ],
                'lines' => array_values($order->items->map(fn (OrderItem $item): array => OrderLine::fromItem($item, $order->event))->all()),
            ],
        ];
    }
}
