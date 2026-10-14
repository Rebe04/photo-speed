<?php

namespace App\Actions\Orders;

use App\Actions\PublicEvents\GetPublicEvent;
use App\Actions\Purchases\GetPurchase;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\User;
use App\Support\OrderLine;

/**
 * La página de la orden (1.13, resources/js/pages/public/orders/show.tsx):
 * lo que se compró, con el precio que quedó fijo al crearla, y su pago
 * (1.14): si se puede pagar, si el banco lo está aprobando y cómo terminó el
 * último intento. Ya pagada, sus fotos para descargar (1.16).
 */
class GetOrder
{
    public function __construct(
        private readonly GetPublicEvent $publicEvent,
        private readonly GetPurchase $purchase,
    ) {}

    /**
     * @return array{event: array<string, mixed>, order: array<string, mixed>, purchase: array<string, mixed>|null}
     */
    public function handle(Order $order, ?User $viewer): array
    {
        $order->load(['event', 'items.photo.photographer.photographerProfile', 'latestPayment']);
        $payment = $order->latestPayment;
        $inProgress = $payment?->isInProgress() ?? false;
        // Se cobró y la orden no quedó pagada (otro monto): no se cobra otra vez.
        $chargedUnpaid = $order->status !== OrderStatus::Paid
            && $order->payments()->where('status', PaymentStatus::Approved)->exists();
        // Pagos aprobados que no pagaron la orden: se devuelven a mano (1.18b).
        $surplus = $order->payments()->whereNotNull('refund_due_at')->orderBy('id')->get();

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
                'surplusPayments' => $surplus->map(fn (Payment $surplus): array => [
                    'amount' => $surplus->chargedPesos(),
                    'refundedAt' => $surplus->refunded_at?->toIso8601String(),
                ])->values()->all(),
                'paymentInProgress' => $inProgress && $order->status !== OrderStatus::Paid,
                'lastPayment' => $payment === null ? null : [
                    'status' => $payment->status->value,
                    'method' => $payment->method,
                ],
                'lines' => array_values($order->items->map(fn (OrderItem $item): array => OrderLine::fromItem($item, $order->event))->all()),
            ],
            'purchase' => $this->purchase($order, $viewer),
        ];
    }

    /**
     * Lo que se puede descargar de la orden pagada. Sus derechos llegan de
     * la cola segundos después del pago (RecordSale): mientras tanto, la
     * página espera (`ready` falso).
     *
     * @return array<string, mixed>|null
     */
    private function purchase(Order $order, ?User $viewer): ?array
    {
        if ($order->status !== OrderStatus::Paid) {
            return null;
        }

        $entitlements = $order->entitlements()->get();

        return [
            'ready' => $entitlements->count() === $order->items->count(),
            // Con la sesión de su cuenta, todas sus compras están en «Mis compras».
            'isBuyer' => $viewer?->id === $order->buyer_id,
            ...$this->purchase->handle($entitlements, fn (Photo $photo): string => route('orders.download', [$order, $photo])),
        ];
    }
}
