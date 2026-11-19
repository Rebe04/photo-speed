<?php

use App\Actions\Orders\WithdrawOrder;
use App\Actions\Payments\PayFreeOrder;
use App\Actions\Payouts\GetFinances;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\BeneficiaryType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\BibDetection;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Support\Revenue;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El reparto en el libro de una orden con cupón (§3.5, tarea 1.27): el
 * compartido especial reparte como siempre lo que se cobró; con el de la
 * plataforma, fotógrafos y organizador cobran como a precio completo y la
 * plataforma pone el descuento, aunque su parte quede en negativo. El libro
 * siempre cuadra con lo cobrado.
 */

beforeEach(function () {
    $this->event = Event::factory()->published(['photo_price' => 15000, 'platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
});

function couponSalePhoto(EventPhotographer $enrollment, string $bib = '612'): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
    BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

    return $photo;
}

/**
 * Una orden pagada con ese cupón, con el descuento repartido entre los
 * ítems según su precio, como la deja CreateOrder.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function couponPaidOrder(Event $event, Coupon $coupon, array $lines): Order
{
    $total = array_sum(array_column($lines, 'price'));
    $discount = $coupon->discountFor($total);
    $shares = Revenue::allocateDiscount(array_column($lines, 'price'), $discount);

    $order = Order::factory()->for($event)->paid()->create([
        'coupon_id' => $coupon->id,
        'subtotal' => $total - $discount,
        'discount' => $discount,
    ]);

    foreach ($lines as $index => $line) {
        $order->items()->create([...$line, 'discount' => $shares[$index]]);
    }

    return $order;
}

/**
 * Las partes de la orden, como «tipo:beneficiario» => monto.
 *
 * @return array<string, int>
 */
function couponLedger(Order $order): array
{
    return LedgerEntry::query()
        ->whereIn('order_item_id', $order->items()->select('id'))
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (LedgerEntry $entry): array => ["{$entry->beneficiary_type->value}:{$entry->beneficiary_id}" => $entry->amount])
        ->all();
}

/**
 * El libro cuadra: sus partes suman lo cobrado menos la pasarela.
 */
function expectBalanced(Order $order): void
{
    $order->refresh();

    expect((int) LedgerEntry::query()->whereIn('order_item_id', $order->items()->select('id'))->sum('amount'))
        ->toBe($order->subtotal - (int) $order->gateway_fee);
}

test('with a shared coupon everyone puts in proportion: the usual split of what was charged', function () {
    $photo = couponSalePhoto($this->enrollment);
    $coupon = Coupon::factory()->shared(500)->create();
    $order = couponPaidOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    // El ejemplo de la especificación: $15.000 con 5 % → se cobran $14.250
    // y la pasarela cobra sobre $14.250.
    $fee = Revenue::gatewayFee(14250);
    $split = Revenue::split(14250, $fee, 1500, 500);

    expect($order->refresh()->only(['subtotal', 'discount', 'gateway_fee']))->toBe(['subtotal' => 14250, 'discount' => 750, 'gateway_fee' => $fee])
        ->and(couponLedger($order))->toBe([
            'platform:' => $split['platform'],
            "organizer:{$this->event->organizer_id}" => $split['organizer'],
            "photographer:{$photo->photographer_id}" => $split['photographers'],
        ]);

    // Quien más gana es quien más pone.
    $full = Revenue::split(15000, Revenue::gatewayFee(15000), 1500, 500);
    expect($full['photographers'] - $split['photographers'])->toBeGreaterThan($full['organizer'] - $split['organizer']);

    expectBalanced($order);
});

test('with a platform coupon the photographer and the organizer get paid as at full price', function () {
    $photo = couponSalePhoto($this->enrollment);
    $coupon = Coupon::factory()->percent(1000)->create();
    $order = couponPaidOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    $full = Revenue::split(15000, Revenue::gatewayFee(15000), 1500, 500);
    $ledger = couponLedger($order);

    expect($ledger["photographer:{$photo->photographer_id}"])->toBe($full['photographers'])
        ->and($ledger["organizer:{$this->event->organizer_id}"])->toBe($full['organizer'])
        ->and($ledger['platform:'])->toBe(13500 - Revenue::gatewayFee(13500) - $full['photographers'] - $full['organizer']);

    expectBalanced($order);
});

test('the part of the platform can be negative when it puts more than it earns', function () {
    $photo = couponSalePhoto($this->enrollment);
    $coupon = Coupon::factory()->percent(5000)->create();
    $order = couponPaidOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    expect(couponLedger($order)['platform:'])->toBeLessThan(0);

    expectBalanced($order);
});

test('a free order pays the photographer and the organizer, and the platform puts it all', function () {
    $photo = couponSalePhoto($this->enrollment);
    $coupon = Coupon::factory()->free()->create();
    $order = couponPaidOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);
    $order->forceFill(['gateway' => PayFreeOrder::GATEWAY, 'gateway_fee' => 0])->save();

    app(RecordSale::class)->handle($order);

    $full = Revenue::split(15000, Revenue::gatewayFee(15000), 1500, 500);

    expect(couponLedger($order))->toBe([
        'platform:' => -$full['photographers'] - $full['organizer'],
        "organizer:{$this->event->organizer_id}" => $full['organizer'],
        "photographer:{$photo->photographer_id}" => $full['photographers'],
    ]);

    expectBalanced($order);
});

test('a package with a coupon is shared among its photographers from what was recorded for them', function () {
    $other = EventPhotographer::factory()->for($this->event)->create();
    couponSalePhoto($this->enrollment);
    couponSalePhoto($this->enrollment);
    couponSalePhoto($other);
    $loose = couponSalePhoto($this->enrollment, '7');
    $coupon = Coupon::factory()->shared(1000)->create();
    $order = couponPaidOrder($this->event, $coupon, [
        ['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 45000],
        ['type' => OrderItemType::Photo, 'photo_id' => $loose->id, 'price' => 15000],
    ]);
    $package = $order->items()->where('type', OrderItemType::Package)->sole();
    $photoItem = $order->items()->where('type', OrderItemType::Photo)->sole();
    $package->photos()->attach(Photo::query()->whereHas('bibDetections', fn ($bibs) => $bibs->where('bib_number', '612'))->pluck('id'));

    app(RecordSale::class)->handle($order);

    // El descuento de $6.000 se reparte según el precio: $4.500 y $1.500.
    expect([$package->refresh()->discount, $photoItem->refresh()->discount])->toBe([4500, 1500]);

    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()])->save();
    app(SettlePackage::class)->handle($package);

    $fees = Revenue::allocateFee([$package->id => 40500, $photoItem->id => 13500], Revenue::gatewayFee(54000));
    $pool = Revenue::split(40500, $fees[$package->id], 1500, 500)['photographers'];
    $shares = LedgerEntry::query()
        ->where('order_item_id', $package->id)
        ->where('beneficiary_type', BeneficiaryType::Photographer)
        ->pluck('amount', 'beneficiary_id')
        ->all();

    // 2 fotos del primero, 1 del segundo.
    expect($shares)->toBe([
        $this->enrollment->user_id => intdiv($pool * 2, 3),
        $other->user_id => intdiv($pool, 3),
    ]);

    expectBalanced($order);
});

test('a free order that is withdrawn has nothing to refund', function () {
    $photo = couponSalePhoto($this->enrollment);
    $coupon = Coupon::factory()->free()->create();
    $order = couponPaidOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);
    $order->forceFill(['gateway' => PayFreeOrder::GATEWAY, 'gateway_fee' => 0])->save();
    $payment = $order->payments()->create([
        'gateway' => PayFreeOrder::GATEWAY,
        'reference' => 'coupon-test',
        'status' => PaymentStatus::Approved,
        'amount' => 0,
        'expires_at' => now(),
    ]);
    app(RecordSale::class)->handle($order);

    app(WithdrawOrder::class)->handle($order);

    // Sin partes en el libro y sin nada que devolver en Devoluciones.
    expect($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and(couponLedger($order))->toBe([])
        ->and($payment->refresh()->refund_due_at)->toBeNull();

    $this->actingAs($order->buyer)->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('order.withdrawn.amount', 0));
});

test('the book of Finances balances with orders of every kind of coupon', function () {
    $photo = couponSalePhoto($this->enrollment);
    couponSalePhoto($this->enrollment);
    $line = fn (): array => [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]];
    $orders = [
        couponPaidOrder($this->event, Coupon::factory()->shared(500)->create(), $line()),
        couponPaidOrder($this->event, Coupon::factory()->percent(5000)->create(), $line()),
        // Casi todo descontado: la comisión de la pasarela llega a ser todo lo cobrado.
        couponPaidOrder($this->event, Coupon::factory()->shared(9900)->create(), $line()),
        couponPaidOrder($this->event, Coupon::factory()->fixed(14900)->create(), $line()),
        couponPaidOrder($this->event, Coupon::factory()->shared(1000)->create(), [
            ['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 45000],
            ['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000],
        ]),
    ];
    $free = couponPaidOrder($this->event, Coupon::factory()->free()->create(), $line());
    $free->forceFill(['gateway' => PayFreeOrder::GATEWAY, 'gateway_fee' => 0])->save();
    $orders[] = $free;

    foreach ($orders as $order) {
        app(RecordSale::class)->handle($order);
        expectBalanced($order);
    }

    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()])->save();
    OrderItem::query()->where('type', OrderItemType::Package)->get()->each(fn (OrderItem $item) => app(SettlePackage::class)->handle($item));

    expect(app(GetFinances::class)->handle()['book']['difference'])->toBe(0);
});

test('the discount of an order is shared among its items without going over the price of any', function (array $prices, int $discount) {
    $shares = Revenue::allocateDiscount($prices, $discount);

    expect(array_sum($shares))->toBe(min($discount, array_sum($prices)));

    foreach ($prices as $id => $price) {
        expect($shares[$id])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($price);
    }
})->with([
    'three equal, almost all' => [[1 => 10000, 2 => 10000, 3 => 10000], 29999],
    'all of it' => [[1 => 12000, 2 => 45000], 57000],
    'more than the total' => [[1 => 12000], 20000],
    'nothing' => [[1 => 12000, 2 => 45000], 0],
    'uneven' => [[1 => 12000, 2 => 45000, 3 => 35000], 10001],
]);

test('a coupon never takes the total below zero and the shared one stops at 99 percent', function () {
    config(['photospeed.min_charge' => 100]);

    expect(Coupon::factory()->fixed(50000)->make()->discountFor(12000))->toBe(12000)
        ->and(Coupon::factory()->free()->make()->discountFor(12000))->toBe(12000)
        ->and(Coupon::factory()->shared(500)->fixed(50000)->make()->discountFor(12000))->toBe(11880)
        ->and(Coupon::factory()->shared(500)->make()->discountFor(15000))->toBe(750);
});

test('a coupon never leaves less than the minimum to pay', function (Closure $coupon, int $total, int $discount) {
    // El mínimo por defecto: $2.000.
    expect($coupon()->discountFor($total))->toBe($discount);
})->with([
    // De la plataforma: lo que quedaría por debajo del mínimo se regala.
    'platform, $100 left: free' => [fn () => Coupon::factory()->fixed(9900)->make(), 10000, 10000],
    'platform, $1.999 left: free' => [fn () => Coupon::factory()->fixed(8001)->make(), 10000, 10000],
    'platform, exactly the minimum left' => [fn () => Coupon::factory()->fixed(8000)->make(), 10000, 8000],
    'platform, 95 %' => [fn () => Coupon::factory()->percent(9500)->make(), 15000, 15000],
    // Compartido: se pagan $2.000.
    'shared, 99 %' => [fn () => Coupon::factory()->shared(9900)->make(), 15000, 13000],
    'shared, fixed almost all' => [fn () => Coupon::factory()->shared()->fixed(14000)->make(), 15000, 13000],
    'shared, a total under the minimum' => [fn () => Coupon::factory()->shared(5000)->make(), 1500, 0],
    'shared, well above the minimum' => [fn () => Coupon::factory()->shared(500)->make(), 15000, 750],
]);

test('the minimum to pay comes from the configuration', function () {
    config(['photospeed.min_charge' => 5000]);

    expect(Coupon::factory()->shared(9000)->make()->discountFor(20000))->toBe(15000)
        ->and(Coupon::factory()->percent(8000)->make()->discountFor(20000))->toBe(20000);
});

test('an order without a coupon keeps the usual split', function () {
    $photo = couponSalePhoto($this->enrollment);
    $order = Order::factory()->for($this->event)->paid()->create(['subtotal' => 15000]);
    $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]);

    app(RecordSale::class)->handle($order);

    $split = Revenue::split(15000, Revenue::gatewayFee(15000), 1500, 500);

    expect(couponLedger($order))->toBe([
        'platform:' => $split['platform'],
        "organizer:{$this->event->organizer_id}" => $split['organizer'],
        "photographer:{$photo->photographer_id}" => $split['photographers'],
    ])->and(OrderItem::query()->sole()->discount)->toBe(0);
});
