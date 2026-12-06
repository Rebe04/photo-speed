<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SurplusReason;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Notifications\OrderWithdrawn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Retracto (docs/ESPECIFICACION.md §9, decisión 23, tarea 1.19c): el
 * comprador deshace una orden pagada en los días hábiles del plazo, si no
 * descargó ninguna de sus fotos.
 *
 * - La orden queda `refunded`: pierde sus derechos de descarga, porque la
 *   fórmula de acceso solo cuenta las órdenes pagadas, y sale de las ventas.
 * - Sus partes del libro se borran si no
 *   entraron a ninguna liquidación. Las que ya están en una (un corte no
 *   espera el retracto, 1.42), por transferir o pagada, se quedan: el
 *   fotógrafo cobra igual y la plataforma asume la devolución.
 * - El pago que la pagó queda por devolver a mano, completo, en
 *   Devoluciones (1.18b). La plataforma asume la comisión de la pasarela.
 * - Al comprador le llega un correo.
 */
class WithdrawOrder
{
    /**
     * @throws ValidationException si ya no se puede deshacer
     */
    public function handle(Order $order): Order
    {
        $order = DB::transaction(function () use ($order): Order {
            // Primero la orden, como al descargar una foto (DownloadPhoto) y
            // al repartir un paquete (SettlePackage).
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== OrderStatus::Paid) {
                throw ValidationException::withMessages(['withdrawal' => __('This order is not paid: there is nothing to undo.')]);
            }

            // La descarga gratis del evento patrocinado (§3.6, 1.28).
            if ($order->isSponsored()) {
                throw ValidationException::withMessages(['withdrawal' => __('In this event the photos are free.')]);
            }

            if (! $order->withdrawalEndsAt()->isFuture()) {
                throw ValidationException::withMessages(['withdrawal' => __('The time to undo this purchase ended on :date.', [
                    'date' => $order->withdrawalEndsAt()->translatedFormat('j \d\e F'),
                ])]);
            }

            if ($order->downloads()->exists()) {
                throw ValidationException::withMessages(['withdrawal' => __('You already downloaded a photo from this order, so it can no longer be undone.')]);
            }

            $payment = $order->payments()
                ->where('status', PaymentStatus::Approved)
                ->whereNull('surplus_reason')
                ->lockForUpdate()
                ->first();
            $entries = LedgerEntry::query()
                ->whereIn('order_item_id', $order->items()->select('id'))
                ->lockForUpdate()
                ->get();

            // Partes que ya están en una liquidación, por transferir o
            // pagada: un corte no espera el retracto (1.42).
            $settled = $entries->filter(fn (LedgerEntry $entry): bool => $entry->payout_id !== null);

            // No debería pasar: el pago que la pagó siempre existe.
            if (! $payment instanceof Payment) {
                Log::critical('An order could not be withdrawn: check it by hand.', ['order' => $order->id]);

                throw ValidationException::withMessages(['withdrawal' => __('We could not undo this purchase. Write to us and we will solve it.')]);
            }

            LedgerEntry::query()->whereKey($entries->reject(fn (LedgerEntry $entry): bool => $entry->payout_id !== null)->modelKeys())->delete();

            if ($settled->isNotEmpty()) {
                Log::notice('An order was withdrawn after its parts were settled: the platform absorbs them.', [
                    'order' => $order->id,
                    'amount' => (int) $settled->sum('amount'),
                ]);
            }

            $order->forceFill([
                'status' => OrderStatus::Refunded,
                'withdrawn_at' => now(),
            ])->save();

            // La orden de $0 (cupón gratis, §3.5) no tiene nada que devolver:
            // no llega a Devoluciones.
            if ($payment->amount > 0) {
                $payment->forceFill([
                    'surplus_reason' => SurplusReason::Withdrawal,
                    'refund_due_at' => now(),
                ])->save();
            }

            return $order;
        });

        $order->buyer->notify(new OrderWithdrawn($order));

        return $order;
    }
}
