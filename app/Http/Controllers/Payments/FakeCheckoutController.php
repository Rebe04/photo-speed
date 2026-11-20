<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Payments\FakeGateway;
use App\Payments\PaymentGateway;
use App\Payments\PaymentUpdate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La página de la pasarela de prueba (FakeGateway), solo en local y en los
 * tests: aprueba o rechaza el pago como lo haría la pasarela, por el mismo
 * camino que su aviso.
 */
class FakeCheckoutController extends Controller
{
    public function show(PaymentGateway $gateway, string $reference): Response
    {
        $payment = $this->payment($gateway, $reference);

        return Inertia::render('public/payments/fake-checkout', [
            'reference' => $payment->reference,
            'amount' => $payment->amount,
            'orderId' => $payment->order_id,
            'returnUrl' => $payment->returnUrl(),
            'status' => $payment->status->value,
        ]);
    }

    public function store(Request $request, PaymentGateway $gateway, ApplyPaymentUpdate $apply, string $reference): RedirectResponse
    {
        $payment = $this->payment($gateway, $reference);
        $status = PaymentStatus::from($request->validate([
            'status' => ['required', Rule::in([PaymentStatus::Approved->value, PaymentStatus::Declined->value])],
        ])['status']);

        $apply->handle($gateway->name(), new PaymentUpdate(
            reference: $payment->reference,
            transactionId: $payment->transaction_id ?? 'fake-'.Str::lower(Str::random(16)),
            status: $status,
            amountInCents: $payment->amount * 100,
            currency: 'COP',
            method: 'FAKE',
            payload: ['status' => $status->value],
        ));

        return redirect($payment->returnUrl());
    }

    private function payment(PaymentGateway $gateway, string $reference): Payment
    {
        abort_unless($gateway instanceof FakeGateway, 404);

        return Payment::query()->where('gateway', $gateway->name())->where('reference', $reference)->firstOrFail();
    }
}
