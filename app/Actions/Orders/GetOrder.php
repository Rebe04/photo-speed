<?php

namespace App\Actions\Orders;

use App\Actions\PublicEvents\GetPublicEvent;
use App\Actions\Purchases\GetPurchase;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SurplusReason;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\User;
use App\Support\InAppBrowser;
use App\Support\OrderHandoff;
use App\Support\OrderLine;

/**
 * La página de la orden (1.13, resources/js/pages/public/orders/show.tsx):
 * lo que se compró, con el precio que quedó fijo al crearla, y su pago
 * (1.14): si se puede pagar, si el banco lo está aprobando y cómo terminó el
 * último intento. Ya pagada, sus fotos para descargar (1.16) y, mientras
 * se pueda, el retracto (1.19c).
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
        $order->load(['event', 'items.photo.photographer.photographerProfile', 'latestPayment', 'coupon:id,code']);
        $payment = $order->latestPayment;
        $inProgress = $payment?->isInProgress() ?? false;
        // Se cobró y la orden no quedó pagada (otro monto): no se cobra otra vez.
        $chargedUnpaid = $order->status !== OrderStatus::Paid && $order->withdrawn_at === null
            && $order->payments()->where('status', PaymentStatus::Approved)->exists();
        // Pagos aprobados que no pagaron la orden: se devuelven a mano (1.18b).
        $surplus = $order->payments()
            ->whereNotNull('refund_due_at')
            ->where('surplus_reason', '!=', SurplusReason::Withdrawal)
            ->orderBy('id')
            ->get();

        return [
            'event' => $this->publicEvent->summary($order->event),
            'order' => [
                'id' => $order->id,
                'status' => $order->status->value,
                'subtotal' => $order->subtotal,
                // El cupón (§3.5): el comprador solo ve un descuento sobre el total.
                'discount' => $order->discount > 0 && $order->coupon !== null
                    ? ['code' => $order->coupon->code, 'amount' => $order->discount]
                    : null,
                'buyerEmail' => $order->buyer_email,
                'createdAt' => $order->created_at?->toIso8601String(),
                'expiresAt' => $order->expiresAt()->toIso8601String(),
                'canPay' => $order->canBePaid() && ! $inProgress && ! $chargedUnpaid,
                // Sin página pública ni ventas (1.41); lo comprado se conserva.
                'eventCancelled' => $order->event->isCancelled(),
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
                'withdrawal' => $this->withdrawal($order),
                'withdrawn' => $this->withdrawn($order),
                'lines' => array_values($order->items->map(fn (OrderItem $item): array => OrderLine::fromItem($item, $order->event))->all()),
            ],
            'purchase' => $this->purchase($order, $viewer),
        ];
    }

    /**
     * El retracto de la orden pagada (§9, 1.19c): hasta cuándo, si todavía no
     * descargó ninguna foto. Si ya descargó o venció el plazo, nada.
     *
     * @return array{endsAt: string}|null
     */
    private function withdrawal(Order $order): ?array
    {
        return $order->canBeWithdrawn() ? ['endsAt' => $order->withdrawalEndsAt()->toIso8601String()] : null;
    }

    /**
     * La orden deshecha: cuándo, cuánto se le devuelve y si ya se hizo.
     *
     * @return array{at: string, amount: int, refundedAt: string|null}|null
     */
    private function withdrawn(Order $order): ?array
    {
        if ($order->withdrawn_at === null) {
            return null;
        }

        $refund = $order->payments()->where('surplus_reason', SurplusReason::Withdrawal)->first();

        return [
            'at' => $order->withdrawn_at->toIso8601String(),
            'amount' => $order->subtotal,
            'refundedAt' => $refund?->refunded_at?->toIso8601String(),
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
            // Desde el navegador de Facebook o Instagram, el enlace firmado
            // para abrirla en Chrome o Safari y descargar allá (1.29).
            'handoffUrl' => InAppBrowser::detect(request()->userAgent()) !== null ? OrderHandoff::url($order) : null,
            ...$this->purchase->handle($entitlements, fn (Photo $photo): string => route('orders.download', [$order, $photo])),
        ];
    }
}
