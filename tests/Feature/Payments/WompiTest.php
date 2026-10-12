<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentGateway;
use App\Payments\WompiGateway;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

/*
 * Wompi (§9, tarea 1.14): la firma de su Web Checkout, sus avisos firmados
 * y las consultas a su API desde el servidor.
 */

beforeEach(function () {
    config([
        'photospeed.payment_gateway' => 'wompi',
        'services.wompi' => [
            'public_key' => 'pub_test_abc',
            'private_key' => 'prv_test_xyz',
            'events_secret' => 'test_events_secret',
            'integrity_secret' => 'test_integrity_secret',
        ],
    ]);
});

function wompiPayment(array $attributes = []): Payment
{
    return Payment::factory()->create(['gateway' => 'wompi', ...$attributes]);
}

/**
 * Una transacción como la manda Wompi.
 *
 * @return array<string, mixed>
 */
function wompiTransaction(Payment $payment, string $status = 'APPROVED', array $overrides = []): array
{
    return [
        'id' => '1234-1610641025-49201',
        'amount_in_cents' => $payment->amount * 100,
        'reference' => $payment->reference,
        'customer_email' => 'ana@example.com',
        'currency' => 'COP',
        'payment_method_type' => 'NEQUI',
        'status' => $status,
        ...$overrides,
    ];
}

/**
 * El evento `transaction.updated`, firmado como lo firma Wompi.
 *
 * @param  list<string>  $properties
 * @return array<string, mixed>
 */
function wompiEvent(array $transaction, string $secret = 'test_events_secret', array $properties = ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'], string $event = 'transaction.updated'): array
{
    $timestamp = 1530291411;
    $data = ['transaction' => $transaction];
    $signed = implode('', array_map(fn (string $property): string => (string) data_get($data, $property), $properties));

    return [
        'event' => $event,
        'data' => $data,
        'environment' => 'test',
        'signature' => ['properties' => $properties, 'checksum' => strtoupper(hash('sha256', $signed.$timestamp.$secret))],
        'timestamp' => $timestamp,
        'sent_at' => '2026-10-12T16:45:05.000Z',
    ];
}

function sendWompiEvent(array $event): TestResponse
{
    return test()->postJson(route('payments.webhook'), $event);
}

test('the checkout carries the amount in cents, the reference and the integrity signature', function () {
    $order = Order::factory()->create(['subtotal' => 45000, 'buyer_email' => 'ana@example.com']);
    $payment = Payment::factory()->for($order)->create([
        'gateway' => 'wompi',
        'reference' => 'ref-1',
        'expires_at' => '2026-10-12 10:30:00',
    ]);

    $url = app(PaymentGateway::class)->createCheckout($payment);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith(WompiGateway::CHECKOUT_URL)
        ->and($query['public-key'])->toBe('pub_test_abc')
        ->and($query['currency'])->toBe('COP')
        ->and($query['amount-in-cents'])->toBe('4500000')
        ->and($query['reference'])->toBe('ref-1')
        // 10:30 en Bogotá son las 15:30 en UTC.
        ->and($query['expiration-time'])->toBe('2026-10-12T15:30:00.000Z')
        ->and($query['signature:integrity'])->toBe(hash('sha256', 'ref-14500000COP2026-10-12T15:30:00.000Ztest_integrity_secret'))
        ->and($query['redirect-url'])->toBe(route('orders.show', $order))
        ->and($query['customer-data:email'])->toBe('ana@example.com');
});

test('a signed approval pays the order, as many times as it arrives', function () {
    Event::fake([OrderPaid::class]);
    $payment = wompiPayment();

    sendWompiEvent(wompiEvent(wompiTransaction($payment)))->assertOk();
    sendWompiEvent(wompiEvent(wompiTransaction($payment)))->assertOk();

    $order = $payment->order->refresh();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->gateway)->toBe('wompi')
        ->and($order->gateway_reference)->toBe('1234-1610641025-49201')
        ->and($payment->refresh()->method)->toBe('NEQUI')
        ->and($payment->payload['status'])->toBe('APPROVED');

    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

test('the signature uses the properties the event names, in its order', function () {
    $payment = wompiPayment();

    sendWompiEvent(wompiEvent(wompiTransaction($payment), properties: ['transaction.reference', 'transaction.status', 'transaction.id']))->assertOk();

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Paid);
});

test('an event with a wrong signature changes nothing', function (Closure $tamper) {
    $payment = wompiPayment();

    sendWompiEvent($tamper(wompiEvent(wompiTransaction($payment, 'DECLINED'))))->assertStatus(400);

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Pending)
        ->and($payment->refresh()->status)->toBe(PaymentStatus::Pending);
})->with([
    'another secret' => [fn (array $event): array => wompiEvent($event['data']['transaction'], secret: 'not-the-secret')],
    'a declined payment turned into an approved one' => [fn (array $event): array => data_set($event, 'data.transaction.status', 'APPROVED') ?? $event],
    'no signature' => [fn (array $event): array => array_diff_key($event, ['signature' => true])],
]);

test('a declined payment keeps the order waiting', function () {
    $payment = wompiPayment();

    sendWompiEvent(wompiEvent(wompiTransaction($payment, 'DECLINED')))->assertOk();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Declined)
        ->and($payment->order->refresh()->status)->toBe(OrderStatus::Pending);
});

test('signed events that are not ours are answered so they are not retried', function (Closure $event) {
    $payment = wompiPayment();

    sendWompiEvent($event($payment))->assertOk();

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Pending);
})->with([
    'another event type' => [fn (Payment $payment): array => wompiEvent(wompiTransaction($payment), event: 'nequi_token.updated')],
    'another reference' => [fn (Payment $payment): array => wompiEvent(wompiTransaction($payment, overrides: ['reference' => 'not-ours']))],
    'an unknown status' => [fn (Payment $payment): array => wompiEvent(wompiTransaction($payment, 'SOMETHING'))],
]);

test('back from Wompi, the order page asks Wompi for the transaction', function () {
    $payment = wompiPayment();
    Http::fake(['sandbox.wompi.co/v1/transactions/tx-77' => Http::response(['data' => wompiTransaction($payment, overrides: ['id' => 'tx-77'])])]);

    $this->actingAs($payment->order->buyer)
        ->get(route('orders.show', ['order' => $payment->order, 'id' => 'tx-77']))
        ->assertOk();

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Paid);
    Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader('Authorization', 'Bearer prv_test_xyz'));
});

test('a transaction of another payment in the return is ignored', function () {
    $payment = wompiPayment();
    $other = wompiPayment();
    Http::fake(['sandbox.wompi.co/v1/transactions/*' => Http::response(['data' => wompiTransaction($other)])]);

    $this->actingAs($payment->order->buyer)->get(route('orders.show', ['order' => $payment->order, 'id' => 'whatever']));

    expect($payment->order->refresh()->status)->toBe(OrderStatus::Pending)
        ->and($other->order->refresh()->status)->toBe(OrderStatus::Pending);
});

test('while the bank approves, the order page asks at most every few seconds', function () {
    $payment = wompiPayment(['transaction_id' => 'tx-1']);
    // Solo Wompi: con el servidor de Vite corriendo, Inertia también pide su SSR.
    Http::fake(['sandbox.wompi.co/*' => Http::response(['data' => wompiTransaction($payment, 'PENDING', ['id' => 'tx-1'])])]);
    $buyer = $payment->order->buyer;

    $this->actingAs($buyer)->get(route('orders.show', $payment->order));
    $this->actingAs($buyer)->get(route('orders.show', $payment->order));

    expect(Http::recorded(fn (ClientRequest $request): bool => str_contains($request->url(), 'sandbox.wompi.co')))->toHaveCount(1);
});

test('reconciling finds the payment whose event was lost', function () {
    $lost = wompiPayment(['created_at' => now()->subMinutes(10)]);
    $recent = wompiPayment(['created_at' => now()->subMinute()]);
    Http::fake(['sandbox.wompi.co/v1/transactions?reference=*' => Http::response(['data' => [
        wompiTransaction($lost, 'DECLINED', ['id' => 'tx-declined']),
        wompiTransaction($lost, 'APPROVED', ['id' => 'tx-approved']),
    ]])]);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($lost->order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($lost->order->gateway_reference)->toBe('tx-approved')
        ->and($recent->order->refresh()->status)->toBe(OrderStatus::Pending);
    Http::assertSentCount(1);
});

test('if Wompi does not answer, nothing changes and it is asked again later', function () {
    $payment = wompiPayment(['created_at' => now()->subMinutes(10)]);
    Http::fake(['*' => Http::failedConnection()]);

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending)
        ->and($payment->checked_at)->not->toBeNull();
});

test('production keys use the production API', function () {
    config(['services.wompi.public_key' => 'pub_prod_abc']);
    $payment = wompiPayment(['transaction_id' => 'tx-1']);
    Http::fake(['production.wompi.co/v1/transactions/tx-1' => Http::response(['data' => wompiTransaction($payment, overrides: ['id' => 'tx-1'])])]);

    expect(app(PaymentGateway::class)->findTransaction($payment)?->transactionId)->toBe('tx-1');
});

test('back without the transaction id, the order page asks Wompi by the reference', function () {
    $payment = wompiPayment();
    Http::fake(['sandbox.wompi.co/v1/transactions?reference=*' => Http::response(['data' => [
        wompiTransaction($payment, 'PENDING', ['id' => 'tx-nequi']),
    ]])]);

    $this->actingAs($payment->order->buyer)
        ->get(route('orders.show', $payment->order))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('order.paymentInProgress', true)
            ->where('order.canPay', false));

    expect($payment->refresh()->transaction_id)->toBe('tx-nequi');
});

test('paying again first asks Wompi whether the last attempt is already being paid', function () {
    $payment = wompiPayment();
    Http::fake(['sandbox.wompi.co/v1/transactions?reference=*' => Http::response(['data' => [
        wompiTransaction($payment, 'PENDING', ['id' => 'tx-pse']),
    ]])]);

    $this->actingAs($payment->order->buyer)
        ->post(route('orders.pay', $payment->order))
        ->assertSessionHasErrors(['payment' => __('Your payment is still being processed.')]);

    expect(Payment::query()->count())->toBe(1);
});

test('an old pending event after the decline of its transaction changes nothing', function () {
    $payment = wompiPayment();

    sendWompiEvent(wompiEvent(wompiTransaction($payment, 'DECLINED')))->assertOk();
    sendWompiEvent(wompiEvent(wompiTransaction($payment, 'PENDING')))->assertOk();

    expect($payment->refresh()->status)->toBe(PaymentStatus::Declined)
        ->and($payment->isInProgress())->toBeFalse();
});
