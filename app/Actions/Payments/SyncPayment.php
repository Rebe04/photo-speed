<?php

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Payments\PaymentGateway;

/**
 * Le pregunta a la pasarela por un intento y aplica lo que diga (1.14): al
 * volver de pagar, mientras la página de la orden espera, y en la
 * conciliación, por si un aviso se perdió.
 */
class SyncPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly ApplyPaymentUpdate $apply,
    ) {}

    /**
     * @param  string|null  $transactionId  la transacción con la que volvió el
     *                                      comprador: solo se aplica si es de este intento.
     */
    public function handle(Payment $payment, ?string $transactionId = null): Payment
    {
        $update = $this->gateway->findTransaction($payment, $transactionId);

        if ($update === null || $update->reference !== $payment->reference) {
            $payment->forceFill(['checked_at' => now()])->save();

            return $payment;
        }

        return $this->apply->handle($payment->gateway, $update) ?? $payment;
    }
}
