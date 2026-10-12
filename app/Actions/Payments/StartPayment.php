<?php

namespace App\Actions\Payments;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * «Pagar» en la página de la orden (docs/ESPECIFICACION.md §9, tarea 1.14):
 * un intento nuevo, con su referencia única, por el `subtotal` de la orden,
 * sin recalcular precios. Devuelve la página de la pasarela.
 */
class StartPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly SyncPayment $sync,
    ) {}

    /**
     * @throws ValidationException si la orden ya no se puede pagar, o si hay
     *                             un pago suyo en proceso en la pasarela.
     */
    public function handle(Order $order): string
    {
        // El último intento puede estar en la pasarela sin que lo sepamos
        // todavía (volvió sin `?id=`): se pregunta antes de abrir otro, fuera
        // de la transacción, porque es una llamada a la pasarela.
        $last = $order->latestPayment()->first();

        if ($last?->status === PaymentStatus::Pending && $last->transaction_id === null) {
            $this->sync->handle($last);
        }

        $payment = DB::transaction(function () use ($order) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->canBePaid() || $order->payments()->where('status', PaymentStatus::Approved)->exists()) {
                throw ValidationException::withMessages(['payment' => __('This order can no longer be paid.')]);
            }

            // Pagar otra vez mientras el banco aprueba el primero cobraría dos veces.
            if ($order->latestPayment?->isInProgress()) {
                throw ValidationException::withMessages(['payment' => __('Your payment is still being processed.')]);
            }

            return $order->payments()->create([
                'gateway' => $this->gateway->name(),
                'reference' => $order->id.'-'.Str::lower((string) Str::ulid()),
                'status' => PaymentStatus::Pending,
                'amount' => $order->subtotal,
                'expires_at' => now()->addMinutes((int) config('photospeed.checkout_minutes')),
            ]);
        });

        return $this->gateway->createCheckout($payment);
    }
}
