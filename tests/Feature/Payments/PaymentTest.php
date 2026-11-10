<?php

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Payments\PaymentGateway;
use App\Payments\PaymentUpdate;
use App\Policies\OrderPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Pagar una orden (§9, tarea 1.14) con la pasarela de prueba, y lo que
 * pasa cuando la pasarela dice cómo terminó: la verdad la da ella, nunca el
 * navegador.
 */

/**
 * Lo que diría la pasarela de este intento.
 */
function gatewaySays(Payment $payment, PaymentStatus $status, ?int $amountInCents = null, ?string $transactionId = null): PaymentUpdate
{
    return new PaymentUpdate(
        reference: $payment->reference,
        transactionId: $transactionId ?? $payment->transaction_id ?? 'tx-'.$payment->id,
        status: $status,
        amountInCents: $amountInCents ?? $payment->amount * 100,
        currency: 'COP',
        method: 'NEQUI',
        payload: ['status' => $status->value],
    );
}

function applyUpdate(PaymentUpdate $update): ?Payment
{
    return app(ApplyPaymentUpdate::class)->handle('fake', $update);
}

test('paying starts an attempt for the order total and goes to the gateway', function () {
    $order = Order::factory()->create(['subtotal' => 45000]);

    $response = $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->post(route('orders.pay', $order));

    $payment = Payment::query()->sole();
    $response->assertRedirect(route('payments.fake.show', $payment->reference));

    expect($payment->order_id)->toBe($order->id)
        ->and($payment->amount)->toBe(45000)
        ->and($payment->gateway)->toBe('fake')
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->reference)->toStartWith("{$order->id}-")
        ->and($payment->expires_at->greaterThan(now()->addMinutes(29)))->toBeTrue();
});

test('an inertia visit leaves the app for the gateway', function () {
    $order = Order::factory()->create();

    $this->actingAs($order->buyer)
        ->post(route('orders.pay', $order), [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('payments.fake.show', Payment::query()->sole()->reference));
});

test('nobody pays an order they cannot see', function () {
    $order = Order::factory()->create();

    $this->post(route('orders.pay', $order))->assertNotFound();

    expect(Payment::query()->count())->toBe(0);
});

test('paying is limited to 60 times an hour per IP without a session and 20 per account', function () {
    $order = Order::factory()->create();
    $tooMany = ['payment' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.'];

    foreach (range(1, 60) as $attempt) {
        $this->post(route('orders.pay', $order))->assertNotFound();
    }

    $this->post(route('orders.pay', $order))->assertSessionHasErrors($tooMany);

    $user = User::factory()->create();

    foreach (range(1, 20) as $attempt) {
        $this->actingAs($user)->post(route('orders.pay', $order))->assertNotFound();
    }

    $this->actingAs($user)->post(route('orders.pay', $order))->assertSessionHasErrors($tooMany);
});

test('a paid or expired order is not paid again', function (array $state) {
    $order = Order::factory()->create($state);

    $this->actingAs($order->buyer)
        ->post(route('orders.pay', $order))
        ->assertSessionHasErrors(['payment' => __('This order can no longer be paid.')]);

    expect(Payment::query()->count())->toBe(0);
})->with([
    'paid' => [['status' => OrderStatus::Paid]],
    'expired' => [['status' => OrderStatus::Expired]],
    // En un closure: fuera del test, now() no tiene todavía la zona horaria de la app.
    'past its deadline' => [fn () => ['created_at' => now()->subHours(25)]],
]);

test('while the bank approves a payment, paying again is refused', function () {
    $order = Order::factory()->create();
    Payment::factory()->for($order)->inProgress()->create();

    $this->actingAs($order->buyer)
        ->post(route('orders.pay', $order))
        ->assertSessionHasErrors(['payment' => __('Your payment is still being processed.')]);

    expect(Payment::query()->count())->toBe(1);
});

test('an attempt that never reached the gateway does not stop paying again', function () {
    $order = Order::factory()->create();
    Payment::factory()->for($order)->create();

    $this->actingAs($order->buyer)->post(route('orders.pay', $order))->assertSessionHasNoErrors();

    expect(Payment::query()->count())->toBe(2)
        ->and(Payment::query()->distinct()->count('reference'))->toBe(2);
});

test('approved at the fake gateway, the order is paid once', function () {
    Event::fake([OrderPaid::class]);
    $order = Order::factory()->create();
    $payment = Payment::factory()->for($order)->create();

    $this->post(route('payments.fake.store', $payment->reference), ['status' => 'approved'])
        ->assertRedirect(route('orders.show', $order));

    $order->refresh();
    $payment->refresh();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->paid_at)->not->toBeNull()
        ->and($order->gateway)->toBe('fake')
        ->and($order->gateway_reference)->toBe($payment->transaction_id)
        ->and($payment->status)->toBe(PaymentStatus::Approved);

    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

test('declined, the order waits for another attempt', function () {
    $order = Order::factory()->create();
    $payment = Payment::factory()->for($order)->create();

    $this->post(route('payments.fake.store', $payment->reference), ['status' => 'declined']);

    expect($order->refresh()->status)->toBe(OrderStatus::Pending)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Declined);

    $this->actingAs($order->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.canPay', true)
            ->where('order.paymentInProgress', false)
            ->where('order.lastPayment', ['status' => 'declined', 'method' => 'FAKE']));
});

test('the fake gateway does not exist with the real one', function () {
    $payment = Payment::factory()->create();
    config(['photospeed.payment_gateway' => 'wompi']);

    $this->get(route('payments.fake.show', $payment->reference))->assertNotFound();
    $this->post(route('payments.fake.store', $payment->reference), ['status' => 'approved'])->assertNotFound();

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Pending);
});

test('the fake gateway does not run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => app(PaymentGateway::class))->toThrow(RuntimeException::class);
});

test('the same update applied twice changes nothing the second time', function () {
    Event::fake([OrderPaid::class]);
    $payment = Payment::factory()->create();

    applyUpdate(gatewaySays($payment, PaymentStatus::Approved));
    $paidAt = $payment->order->refresh()->paid_at;
    $this->travel(1)->minutes();
    applyUpdate(gatewaySays($payment, PaymentStatus::Approved));

    expect($payment->order->refresh()->paid_at->equalTo($paidAt))->toBeTrue();
    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

test('an amount that is not the order total does not pay it', function (int $cents, string $currency) {
    $payment = Payment::factory()->create();
    $update = gatewaySays($payment, PaymentStatus::Approved, $cents);

    applyUpdate(new PaymentUpdate($update->reference, $update->transactionId, $update->status, $update->amountInCents, $currency, null, []));

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Pending)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Approved);
})->with([
    'less' => [100, 'COP'],
    'in pesos, not cents' => [45000, 'COP'],
    'another currency' => [4500000, 'USD'],
]);

test('a declined attempt that the gateway later approves pays the order', function () {
    $payment = Payment::factory()->create();

    applyUpdate(gatewaySays($payment, PaymentStatus::Declined, transactionId: 'tx-1'));
    applyUpdate(gatewaySays($payment, PaymentStatus::Approved, transactionId: 'tx-2'));

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->order->gateway_reference)->toBe('tx-2');
});

test('an approved attempt stays approved', function () {
    $payment = Payment::factory()->create();

    applyUpdate(gatewaySays($payment, PaymentStatus::Approved));
    applyUpdate(gatewaySays($payment, PaymentStatus::Voided));

    expect($payment->refresh()->status)->toBe(PaymentStatus::Approved)
        ->and($payment->order->refresh()->status)->toBe(OrderStatus::Paid);
});

test('a pending update keeps the attempt in progress', function () {
    $payment = Payment::factory()->create();

    applyUpdate(gatewaySays($payment, PaymentStatus::Pending));

    expect($payment->refresh()->isInProgress())->toBeTrue()
        ->and($payment->method)->toBe('NEQUI');
});

test('an order paid after it expired is paid: the money was charged', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Expired]);
    $payment = Payment::factory()->for($order)->create();

    applyUpdate(gatewaySays($payment, PaymentStatus::Approved));

    expect($order->refresh()->status)->toBe(OrderStatus::Paid);
});

test('a second approved payment leaves the order paid by the first', function () {
    $order = Order::factory()->create();
    $first = Payment::factory()->for($order)->create();
    $second = Payment::factory()->for($order)->create();

    applyUpdate(gatewaySays($first, PaymentStatus::Approved, transactionId: 'tx-first'));
    applyUpdate(gatewaySays($second, PaymentStatus::Approved, transactionId: 'tx-second'));

    expect($order->refresh()->gateway_reference)->toBe('tx-first')
        ->and($second->refresh()->status)->toBe(PaymentStatus::Approved);
});

test('an update for a reference that is not ours is ignored', function () {
    $payment = Payment::factory()->make(['reference' => 'someone-else']);

    expect(applyUpdate(gatewaySays($payment, PaymentStatus::Approved)))->toBeNull();
});

test('the order page waits while the bank approves the payment', function () {
    $order = Order::factory()->create();
    Payment::factory()->for($order)->inProgress()->create();

    $this->actingAs($order->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.canPay', false)
            ->where('order.paymentInProgress', true)
            ->where('order.expiresAt', $order->expiresAt()->toIso8601String()));
});

test('orders expire after a day without payment', function () {
    $old = Order::factory()->create(['created_at' => now()->subHours(25)]);
    $recent = Order::factory()->create(['created_at' => now()->subHours(23)]);
    $paid = Order::factory()->create(['created_at' => now()->subHours(25), 'status' => OrderStatus::Paid]);

    $this->artisan('orders:expire')->assertSuccessful();

    expect($old->refresh()->status)->toBe(OrderStatus::Expired)
        ->and($recent->refresh()->status)->toBe(OrderStatus::Pending)
        ->and($paid->refresh()->status)->toBe(OrderStatus::Paid);
});

test('attempts that never reached the gateway close once checked after their deadline', function () {
    $abandoned = Payment::factory()->create(['expires_at' => now()->subHours(2), 'checked_at' => now()->subHour()]);
    $unchecked = Payment::factory()->create(['expires_at' => now()->subHours(2), 'checked_at' => now()->subHours(3)]);
    $inProgress = Payment::factory()->inProgress()->create(['expires_at' => now()->subHours(2), 'checked_at' => now()]);
    $fresh = Payment::factory()->create(['checked_at' => now()]);

    $this->artisan('orders:expire')->assertSuccessful();

    expect($abandoned->refresh()->status)->toBe(PaymentStatus::Expired)
        ->and($unchecked->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($inProgress->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($fresh->refresh()->status)->toBe(PaymentStatus::Pending);
});

test('the fake gateway shows the attempt to approve or decline', function () {
    $payment = Payment::factory()->create();

    $this->get(route('payments.fake.show', $payment->reference))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/payments/fake-checkout')
            ->where('reference', $payment->reference)
            ->where('amount', $payment->amount)
            ->where('status', 'pending'));
});

test('reconciling runs every ten minutes and expiring every hour, on one server', function (string $command, string $expression) {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, $command));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe($expression)
        ->and($event->onOneServer)->toBeTrue();
})->with([
    ['payments:reconcile', '*/10 * * * *'],
    ['orders:expire', '0 * * * *'],
]);

test('a charge that did not pay the order stops paying again', function () {
    $order = Order::factory()->create();
    $payment = Payment::factory()->for($order)->create();
    applyUpdate(gatewaySays($payment, PaymentStatus::Approved, 100));

    $this->actingAs($order->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'pending')
            ->where('order.chargedUnpaid', true)
            ->where('order.canPay', false));

    $this->actingAs($order->buyer)
        ->post(route('orders.pay', $order))
        ->assertSessionHasErrors(['payment' => __('This order can no longer be paid.')]);
});

test('an attempt for another amount than the order total does not pay it', function () {
    $order = Order::factory()->create(['subtotal' => 45000]);
    $payment = Payment::factory()->for($order)->create(['amount' => 30000]);

    applyUpdate(gatewaySays($payment, PaymentStatus::Approved));

    expect($order->refresh()->status)->toBe(OrderStatus::Pending);
});
