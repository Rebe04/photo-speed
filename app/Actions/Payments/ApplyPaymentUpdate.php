<?php

namespace App\Actions\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SurplusReason;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentUpdate;
use App\Support\Revenue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Lo que la pasarela dice de una transacción, aplicado al intento y a su
 * orden (docs/ESPECIFICACION.md §9, tarea 1.14). Llega por el aviso firmado,
 * por la consulta desde la página de la orden o por la conciliación, y las
 * veces que sea: aplicarlo de nuevo no cambia nada.
 *
 * - Un intento aprobado ya no cambia. Uno rechazado sí puede aprobarse: lo
 *   que manda es que la pasarela cobró.
 * - La orden queda pagada solo si se cobró lo que vale, en pesos. También si
 *   ya había vencido: el dinero ya se cobró. Su comisión de la pasarela se
 *   calcula con la tarifa del contrato, porque Wompi no la informa (1.15).
 * - Un pago aprobado que no paga su orden (un segundo pago de una orden ya
 *   pagada, o un monto distinto) queda marcado para devolverlo a mano: el
 *   admin lo ve en Devoluciones (1.18b). La página de la orden lo dice y no
 *   deja pagar otra vez.
 * - Un PENDING que llega después del resultado de su transacción no cambia
 *   nada.
 */
class ApplyPaymentUpdate
{
    public function handle(string $gateway, PaymentUpdate $update): ?Payment
    {
        $orderId = Payment::query()->where('gateway', $gateway)->where('reference', $update->reference)->value('order_id');

        if ($orderId === null) {
            Log::warning('Payment update for an unknown reference.', ['gateway' => $gateway, 'reference' => $update->reference]);

            return null;
        }

        return DB::transaction(function () use ($gateway, $update, $orderId): Payment {
            // Primero la orden, como al empezar a pagar y al vencer.
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('gateway', $gateway)->where('reference', $update->reference)->lockForUpdate()->firstOrFail();

            $payment->checked_at = now();

            if ($payment->status === PaymentStatus::Approved) {
                if ($update->status !== PaymentStatus::Approved || $update->transactionId !== $payment->transaction_id) {
                    Log::critical('An approved payment changed at the gateway: check it by hand.', [
                        'payment' => $payment->id,
                        'transaction' => $update->transactionId,
                        'status' => $update->status->value,
                    ]);
                }

                $payment->save();

                return $payment;
            }

            // Un PENDING viejo de la misma transacción, que llega después de su
            // rechazo, no la vuelve a poner en proceso.
            if ($update->status === PaymentStatus::Pending && $update->transactionId === $payment->transaction_id
                && $payment->status !== PaymentStatus::Pending) {
                $payment->save();

                return $payment;
            }

            $payment->fill([
                'transaction_id' => $update->transactionId,
                'status' => $update->status,
                'method' => $update->method,
                'payload' => $update->payload,
                ...$update->status === PaymentStatus::Approved
                    ? ['charged_cents' => $update->amountInCents, 'charged_currency' => $update->currency]
                    : [],
            ])->save();

            if ($update->status === PaymentStatus::Approved) {
                $this->pay($order, $payment, $gateway, $update);
            }

            return $payment;
        });
    }

    private function pay(Order $order, Payment $payment, string $gateway, PaymentUpdate $update): void
    {
        if ($update->currency !== 'COP' || $update->amountInCents !== $payment->amount * 100 || $payment->amount !== $order->subtotal) {
            Log::critical('The gateway charged an amount that is not the order total: refund it by hand.', [
                'order' => $order->id,
                'payment' => $payment->id,
                'charged' => $update->amountInCents,
                'currency' => $update->currency,
            ]);
            $this->markSurplus($payment, SurplusReason::Amount);

            return;
        }

        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired], true)) {
            Log::critical('A second payment was approved for the same order: refund it by hand.', [
                'order' => $order->id,
                'payment' => $payment->id,
            ]);
            $this->markSurplus($payment, SurplusReason::Duplicate);

            return;
        }

        $order->forceFill([
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'gateway' => $gateway,
            'gateway_reference' => $update->transactionId,
            'gateway_fee' => Revenue::gatewayFee($order->subtotal),
        ])->save();

        OrderPaid::dispatch($order);
    }

    private function markSurplus(Payment $payment, SurplusReason $reason): void
    {
        $payment->forceFill(['surplus_reason' => $reason, 'refund_due_at' => now()])->save();
    }
}
