<?php

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SurplusReason;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\SurplusPaymentRefunded;
use App\Payments\PaymentUpdate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Pagos sobrantes (§9, tarea 1.18b): los pagos aprobados que no pagaron su
 * orden quedan marcados, el admin los devuelve a mano, registra la
 * referencia y al comprador le llega un correo.
 */

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
});

/**
 * La pasarela aprueba el intento, por este monto en centavos.
 */
function approveAtGateway(Payment $payment, ?int $cents = null, string $currency = 'COP', string $method = 'NEQUI'): void
{
    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate(
        reference: $payment->reference,
        transactionId: 'tx-'.$payment->id,
        status: PaymentStatus::Approved,
        amountInCents: $cents ?? $payment->amount * 100,
        currency: $currency,
        method: $method,
        payload: [],
    ));
}

/**
 * Una orden pagada con un segundo pago aprobado, que hay que devolver.
 */
function duplicatePayment(?User $buyer = null): Payment
{
    $order = Order::factory()->for($buyer ?? User::factory(), 'buyer')->create(['subtotal' => 45000]);
    $first = Payment::factory()->for($order)->create();
    $second = Payment::factory()->for($order)->create();
    approveAtGateway($first);
    approveAtGateway($second);

    return $second->refresh();
}

test('a second approved payment of a paid order is marked to refund', function () {
    $payment = duplicatePayment();
    $first = $payment->order->payments()->oldest('id')->first();

    expect($payment->surplus_reason)->toBe(SurplusReason::Duplicate)
        ->and($payment->refund_due_at)->not->toBeNull()
        ->and($payment->charged_cents)->toBe(4500000)
        ->and($payment->charged_currency)->toBe('COP')
        ->and($payment->chargedPesos())->toBe(45000)
        ->and($payment->isRefundDue())->toBeTrue()
        ->and($first->refund_due_at)->toBeNull()
        ->and($first->charged_cents)->toBe(4500000)
        ->and($payment->order->status)->toBe(OrderStatus::Paid);
});

test('a charge for another amount is marked to refund with what was charged', function (int $cents, string $currency, ?int $pesos) {
    $payment = Payment::factory()->create();

    approveAtGateway($payment, $cents, $currency);
    $payment->refresh();

    expect($payment->surplus_reason)->toBe(SurplusReason::Amount)
        ->and($payment->refund_due_at)->not->toBeNull()
        ->and($payment->charged_cents)->toBe($cents)
        ->and($payment->chargedPesos())->toBe($pesos)
        ->and($payment->order->refresh()->status)->toBe(OrderStatus::Pending);
})->with([
    'less' => [2000000, 'COP', 20000],
    'another currency' => [4500000, 'USD', null],
]);

test('a normal approval stores what was charged and is not extra', function () {
    $payment = Payment::factory()->create();

    approveAtGateway($payment);
    $payment->refresh();

    expect($payment->charged_cents)->toBe($payment->amount * 100)
        ->and($payment->charged_currency)->toBe('COP')
        ->and($payment->surplus_reason)->toBeNull()
        ->and($payment->refund_due_at)->toBeNull()
        ->and($payment->order->refresh()->status)->toBe(OrderStatus::Paid);
});

test('a declined attempt later approved for another amount is marked to refund', function () {
    $payment = Payment::factory()->create();
    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate($payment->reference, 'tx-declined', PaymentStatus::Declined, $payment->amount * 100, 'COP', 'PSE', []));

    approveAtGateway($payment, 100);
    $payment->refresh();

    expect($payment->surplus_reason)->toBe(SurplusReason::Amount)
        ->and($payment->charged_cents)->toBe(100)
        ->and($payment->transaction_id)->toBe('tx-'.$payment->id)
        ->and($payment->order->refresh()->status)->toBe(OrderStatus::Pending);
});

test('the same approval applied twice marks the payment once', function () {
    $payment = duplicatePayment();
    $dueAt = $payment->refund_due_at;
    $this->travel(5)->minutes();

    approveAtGateway($payment);

    expect($payment->refresh()->refund_due_at->equalTo($dueAt))->toBeTrue();
});

test('the database refuses a refund without its reference or one of a payment that is not extra', function (bool $extra, bool $refunded, bool $withReference) {
    $payment = Payment::factory()->create();
    $state = [
        ...$extra ? ['refund_due_at' => now()] : [],
        ...$refunded ? ['refunded_at' => now(), 'refunded_by' => $this->admin->id] : [],
        ...$withReference ? ['refund_reference' => 'R1'] : [],
    ];

    expect(fn () => $payment->forceFill($state)->save())->toThrow(QueryException::class);
})->with([
    'refunded without being extra' => [false, true, true],
    'extra without a reason' => [true, false, false],
]);

test('the database refuses a refund without its reference', function () {
    $payment = duplicatePayment();

    expect(fn () => $payment->forceFill(['refunded_at' => now(), 'refunded_by' => $this->admin->id])->save())->toThrow(QueryException::class);
});

test('the refunds page lists the payments to refund first, the oldest first, then the refunded ones', function () {
    $buyer = User::factory()->create(['name' => 'Pedro Pérez', 'email' => 'pedro@example.com', 'phone' => '3001234567']);
    $older = duplicatePayment($buyer);
    $this->travel(1)->hours();
    $newer = duplicatePayment();
    $refunded = duplicatePayment();
    $refunded->forceFill(['refunded_at' => now(), 'refunded_by' => $this->admin->id, 'refund_reference' => 'TRF 1'])->save();
    Payment::factory()->create(['status' => PaymentStatus::Approved]);

    $this->actingAs($this->admin)
        ->get(route('admin.refunds.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/finances/refunds')
            ->where('pending', 2)
            ->has('payments', 3)
            ->where('payments.0.id', $older->id)
            ->where('payments.0.reason', 'duplicate')
            ->where('payments.0.charged', ['cents' => 4500000, 'currency' => 'COP'])
            ->where('payments.0.method', 'NEQUI')
            ->where('payments.0.transactionId', 'tx-'.$older->id)
            ->where('payments.0.refundedAt', null)
            ->where('payments.0.buyer.name', 'Pedro Pérez')
            ->where('payments.0.buyer.email', 'pedro@example.com')
            ->where('payments.0.buyer.phone', '3001234567')
            ->where('payments.0.order.id', $older->order_id)
            ->where('payments.0.canRefund', true)
            ->where('payments.1.id', $newer->id)
            ->where('payments.2.id', $refunded->id)
            ->where('payments.2.refundReference', 'TRF 1')
            ->where('payments.2.refundedBy', $this->admin->name));
});

test('Finanzas tells how many payments are waiting for a refund', function () {
    duplicatePayment();

    $this->actingAs($this->admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page->where('pendingRefunds', 1));
});

test('registering a refund records it and emails the buyer', function () {
    $buyer = User::factory()->create();
    $payment = duplicatePayment($buyer);

    $this->actingAs($this->admin)
        ->from(route('admin.refunds.index'))
        ->post(route('admin.payments.refund', $payment), ['reference' => '  TRF 88213 ', 'refunded_on' => today()->toDateString()])
        ->assertRedirect(route('admin.refunds.index'))
        ->assertSessionHasNoErrors();

    $payment->refresh();

    expect($payment->refunded_at)->not->toBeNull()
        ->and($payment->refunded_by)->toBe($this->admin->id)
        ->and($payment->refund_reference)->toBe('TRF 88213')
        ->and($payment->isRefundDue())->toBeFalse();

    Notification::assertSentToTimes($buyer, SurplusPaymentRefunded::class, 1);
    Notification::assertSentTo($buyer, SurplusPaymentRefunded::class, function (SurplusPaymentRefunded $notification) use ($buyer, $payment) {
        $mail = $notification->toMail($buyer);

        return $mail->subject === 'Te devolvimos $45.000'
            && in_array("Te devolvimos \$45.000 de un pago que recibimos para la orden {$payment->order_id} ({$payment->order->event->name}).", $mail->introLines, true)
            && in_array('La orden ya estaba pagada, así que ese pago sobraba. Tus fotos siguen siendo tuyas.', $mail->introLines, true)
            && collect($mail->introLines)->contains(fn (string $line) => str_contains($line, 'Referencia: TRF 88213.'));
    });
});

test('the email of a refunded charge for another amount says the order was not paid', function () {
    $payment = Payment::factory()->create();
    approveAtGateway($payment, 2000000);

    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->toDateString()]);

    $buyer = $payment->order->buyer;

    Notification::assertSentTo($buyer, SurplusPaymentRefunded::class, fn (SurplusPaymentRefunded $notification) => in_array(
        'El pago no coincidía con el total de la orden, así que la orden no quedó pagada con él.',
        $notification->toMail($buyer)->introLines,
        true,
    ) && $notification->toMail($buyer)->subject === 'Te devolvimos $20.000');
});

test('a refund registered on an earlier day keeps that day', function () {
    $payment = duplicatePayment();
    $this->travel(3)->days();

    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->subDay()->toDateString()])
        ->assertSessionHasNoErrors();

    expect($payment->refresh()->refunded_at->toDateString())->toBe(today()->subDay()->toDateString());
});

test('a refund dated the day of an afternoon charge is not earlier than the charge', function () {
    $this->travelTo(now()->setTime(15, 0));
    $payment = duplicatePayment();
    $this->travel(1)->days();

    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->subDay()->toDateString()])
        ->assertSessionHasNoErrors();

    $payment->refresh();

    expect($payment->refunded_at->greaterThanOrEqualTo($payment->refund_due_at))->toBeTrue();
});

test('a refund is registered once', function () {
    $payment = duplicatePayment();
    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->toDateString()]);

    $this->post(route('admin.payments.refund', $payment), ['reference' => 'R2', 'refunded_on' => today()->toDateString()])
        ->assertSessionHasErrors(['payment' => 'Esta devolución ya se registró.']);

    expect($payment->refresh()->refund_reference)->toBe('R1');
    Notification::assertSentToTimes($payment->order->buyer, SurplusPaymentRefunded::class, 1);
});

test('a payment that paid its order is not refunded', function () {
    $order = Order::factory()->create();
    $payment = Payment::factory()->for($order)->create();
    approveAtGateway($payment);

    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->toDateString()])
        ->assertSessionHasErrors(['payment' => 'Este pago pagó su orden: no hay nada que devolver.']);

    expect($payment->refresh()->refunded_at)->toBeNull();
    Notification::assertNothingSent();
});

test('the refund needs a reference and a day between the charge and today', function (string $reference, string|int $day, string $field) {
    $payment = duplicatePayment();

    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), [
            'reference' => $reference,
            'refunded_on' => is_int($day) ? today()->addDays($day)->toDateString() : $day,
        ])
        ->assertSessionHasErrors($field);

    expect($payment->refresh()->refunded_at)->toBeNull();
})->with([
    'no reference' => [' ', 0, 'reference'],
    'tomorrow' => ['R1', 1, 'refunded_on'],
    'before the charge' => ['R1', -1, 'refunded_on'],
    'not a date' => ['R1', 'ayer', 'refunded_on'],
]);

test('an admin does not register the refund of their own purchase', function () {
    $payment = duplicatePayment($this->admin);

    $this->actingAs($this->admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->toDateString()])
        ->assertForbidden();

    $this->get(route('admin.refunds.index'))
        ->assertInertia(fn (Assert $page) => $page->where('payments.0.canRefund', false));
});

test('the admin order page shows the extra payment with its refund', function () {
    $payment = duplicatePayment();

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $payment->order))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 2)
            ->where('payments.0.paidOrder', true)
            ->where('payments.0.surplus', null)
            ->where('payments.1.paidOrder', false)
            ->where('payments.1.surplus.id', $payment->id)
            ->where('payments.1.surplus.reason', 'duplicate')
            ->where('payments.1.surplus.canRefund', true));

    $this->get(route('admin.sales.events.show', $payment->order->event_id))
        ->assertInertia(fn (Assert $page) => $page->where('orders.0.refundDue', true));
});

test('the buyer sees on the paid order that the repeated payment is being refunded, then refunded', function () {
    $payment = duplicatePayment();
    $order = $payment->order;

    $this->actingAs($order->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'paid')
            ->where('order.surplusPayments', [['amount' => 45000, 'refundedAt' => null]]));

    $payment->forceFill(['refunded_at' => now(), 'refunded_by' => $this->admin->id, 'refund_reference' => 'R1'])->save();

    $this->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.surplusPayments.0.refundedAt', $payment->refunded_at->toIso8601String()));
});

test('an order charged for another amount still cannot be paid after the refund', function () {
    $payment = Payment::factory()->create();
    approveAtGateway($payment, 2000000);
    $payment->refresh()->forceFill(['refunded_at' => now(), 'refunded_by' => $this->admin->id, 'refund_reference' => 'R1'])->save();
    $order = $payment->order;

    $this->actingAs($order->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'pending')
            ->where('order.chargedUnpaid', true)
            ->where('order.canPay', false)
            ->where('order.surplusPayments', [['amount' => 20000, 'refundedAt' => $payment->refunded_at->toIso8601String()]]));

    $this->post(route('orders.pay', $order))->assertSessionHasErrors('payment');
});
