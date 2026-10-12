<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Pasarela de prueba, solo para local y los tests (config
 * `photospeed.payment_gateway`): una página de la app aprueba o rechaza el
 * pago (FakeCheckoutController), sin credenciales. En producción no arranca.
 */
class FakeGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function createCheckout(Payment $payment): string
    {
        return route('payments.fake.show', $payment->reference);
    }

    public function handleWebhook(Request $request): ?PaymentUpdate
    {
        throw new InvalidWebhook('The fake gateway sends no events.');
    }

    public function findTransaction(Payment $payment, ?string $transactionId = null): ?PaymentUpdate
    {
        return null;
    }
}
