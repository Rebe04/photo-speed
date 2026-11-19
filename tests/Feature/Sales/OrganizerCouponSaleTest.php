<?php

use App\Actions\Payouts\GetFinances;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\OrderItemType;
use App\Models\BibDetection;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Support\Revenue;

/*
 * El reparto de una orden con un cupón del organizador (§3.5, tarea 1.27b).
 * Ninguno toca la parte de la plataforma, que cobra como a precio completo:
 * el del organizador lo pone él solo, hasta lo que gana en la orden; el
 * compartido del evento lo ponen él y los fotógrafos en proporción a lo que
 * ganan, hasta el menor máximo que aceptaron los fotógrafos con fotos.
 */

beforeEach(function () {
    $this->event = Event::factory()->published([
        'photo_price' => 15000,
        'platform_fee_bps' => 1200,
        'organizer_fee_bps' => 800,
        'max_shared_discount_bps' => 2000,
    ])->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create(['photos_count' => 2, 'shared_discount_bps' => 2000]);
});

function organizerCouponPhoto(EventPhotographer $enrollment, string $bib = '612'): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
    BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

    return $photo;
}

/**
 * Una orden pagada con ese cupón, con el descuento y su tope por orden
 * como los deja CreateOrder.
 *
 * @param  list<array<string, mixed>>  $lines
 */
function organizerCouponOrder(Event $event, Coupon $coupon, array $lines): Order
{
    $prices = array_column($lines, 'price');
    $discount = $coupon->discountForCart($prices, $event->refresh());
    $shares = Revenue::allocateDiscount($prices, $discount);

    $order = Order::factory()->for($event)->paid()->create([
        'coupon_id' => $coupon->id,
        'subtotal' => array_sum($prices) - $discount,
        'discount' => $discount,
    ]);

    foreach ($lines as $index => $line) {
        $order->items()->create([...$line, 'discount' => $shares[$index]]);
    }

    return $order;
}

/**
 * @return array<string, int>
 */
function organizerCouponLedger(Order $order): array
{
    return LedgerEntry::query()
        ->whereIn('order_item_id', $order->items()->select('id'))
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (LedgerEntry $entry): array => ["{$entry->beneficiary_type->value}:{$entry->beneficiary_id}" => $entry->amount])
        ->all();
}

function expectOrganizerCouponBalanced(Order $order): void
{
    $order->refresh();

    expect((int) LedgerEntry::query()->whereIn('order_item_id', $order->items()->select('id'))->sum('amount'))
        ->toBe($order->subtotal - (int) $order->gateway_fee);
}

test('with the coupon of the organizer only he puts the discount: the spec example', function () {
    $photo = organizerCouponPhoto($this->enrollment);
    $coupon = Coupon::factory()->organizer(500)->for($this->event)->create();
    $order = organizerCouponOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    // §3.5: $15.000 con 5 %, plataforma 12 % y organizador 8 %. Sin cupón:
    // $1.644, $1.095 y $10.955. La plataforma y el fotógrafo cobran igual.
    expect(organizerCouponLedger($order))->toBe([
        'platform:' => 1644,
        "organizer:{$this->event->organizer_id}" => 369,
        "photographer:{$photo->photographer_id}" => 10955,
    ])->and($order->items()->sole()->only(['discount', 'organizer_cost', 'photographers_cost']))
        // Le cuesta $726 y no $750: la pasarela cobra menos sobre lo descontado.
        ->toBe(['discount' => 750, 'organizer_cost' => 726, 'photographers_cost' => 0]);

    expectOrganizerCouponBalanced($order);
});

test('with the shared coupon of the event the organizer and the photographers put it in proportion', function () {
    $photo = organizerCouponPhoto($this->enrollment);
    $coupon = Coupon::factory()->eventShared(500)->for($this->event)->create();
    $order = organizerCouponOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    // §3.5: la plataforma cobra como a precio completo ($1.644, más el
    // residuo de $1); el resto se reparte 1.095 : 10.955.
    expect(organizerCouponLedger($order))->toBe([
        'platform:' => 1645,
        "organizer:{$this->event->organizer_id}" => 1029,
        "photographer:{$photo->photographer_id}" => 10294,
    ])->and($order->items()->sole()->only(['organizer_cost', 'photographers_cost']))
        ->toBe(['organizer_cost' => 66, 'photographers_cost' => 661]);

    expectOrganizerCouponBalanced($order);
});

test('the coupon of the organizer never goes over what he earns in the order', function () {
    $photo = organizerCouponPhoto($this->enrollment);
    $coupon = Coupon::factory()->fixed(10000)->state(['funding' => 'organizer'])->for($this->event)->create();
    $order = organizerCouponOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    $full = Revenue::split(15000, Revenue::gatewayFee(15000), 1200, 800);
    $ledger = organizerCouponLedger($order);

    // Descuenta lo que el organizador gana a precio completo, no $10.000.
    expect($order->discount)->toBe($full['organizer'])
        ->and($ledger['platform:'])->toBe($full['platform'])
        ->and($ledger["photographer:{$photo->photographer_id}"])->toBe($full['photographers'])
        ->and($ledger["organizer:{$this->event->organizer_id}"] ?? 0)->toBeGreaterThanOrEqual(0);

    expectOrganizerCouponBalanced($order);
});

test('an organizer with a 0 percent fee has nothing to discount', function () {
    $this->event->rules->forceFill(['organizer_fee_bps' => 0])->save();
    $coupon = Coupon::factory()->organizer(500)->for($this->event)->create();

    expect($coupon->discountForCart([15000], $this->event->refresh()))->toBe(0);
});

test('the shared coupon of the event never touches the part of the platform, even near the maximum', function () {
    $this->event->rules->forceFill(['max_shared_discount_bps' => 8800])->save();
    $this->enrollment->forceFill(['shared_discount_bps' => 8800])->save();
    $photo = organizerCouponPhoto($this->enrollment);
    $coupon = Coupon::factory()->eventShared(8800)->for($this->event)->create();
    $order = organizerCouponOrder($this->event, $coupon, [['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]]);

    app(RecordSale::class)->handle($order);

    $full = Revenue::split(15000, Revenue::gatewayFee(15000), 1200, 800);
    $ledger = organizerCouponLedger($order);

    // Nunca descuenta más de lo que ganan el organizador y los fotógrafos.
    expect($order->discount)->toBeLessThanOrEqual($full['organizer'] + $full['photographers'])
        ->and($ledger['platform:'])->toBeGreaterThanOrEqual($full['platform']);

    expectOrganizerCouponBalanced($order);
});

test('the shared coupon of the event stops at the lowest maximum the photographers with photos accepted', function () {
    $other = EventPhotographer::factory()->for($this->event)->create(['photos_count' => 3, 'shared_discount_bps' => 1000]);
    // Sin fotos no cuenta: no tiene nada que se venda con el cupón.
    EventPhotographer::factory()->for($this->event)->create(['photos_count' => 0, 'shared_discount_bps' => null]);
    $coupon = Coupon::factory()->eventShared(1500)->for($this->event)->create();

    expect($this->event->refresh()->sharedDiscountCapBps())->toBe(1000)
        ->and($coupon->discountForCart([20000], $this->event))->toBe(2000);

    // Uno con fotos que no aceptó ninguno: no hay compartido del evento.
    $other->forceFill(['shared_discount_bps' => null])->save();

    expect($this->event->sharedDiscountCapBps())->toBe(0)
        ->and($coupon->discountForCart([20000], $this->event))->toBe(0);

    // Sin regla, tampoco.
    $other->forceFill(['shared_discount_bps' => 2000])->save();
    $this->event->rules->forceFill(['max_shared_discount_bps' => null])->save();

    expect($this->event->refresh()->sharedDiscountCapBps())->toBe(0);
});

test('a coupon of the organizer never makes the order free: it charges the minimum', function () {
    $this->event->rules->forceFill(['photo_price' => 2500, 'organizer_fee_bps' => 8000, 'platform_fee_bps' => 1000])->save();
    $coupon = Coupon::factory()->fixed(2400)->state(['funding' => 'organizer'])->for($this->event)->create();

    // El tope por orden lo dejaría en menos de $2.000: se paga el mínimo.
    expect($coupon->discountForCart([2500], $this->event->refresh()))->toBe(500);
});

test('a package with the shared coupon of the event is shared among its photographers, and the book balances', function () {
    $second = EventPhotographer::factory()->for($this->event)->create(['photos_count' => 1, 'shared_discount_bps' => 2000]);
    $photo = organizerCouponPhoto($this->enrollment);
    organizerCouponPhoto($this->enrollment);
    organizerCouponPhoto($second);

    $orders = [
        organizerCouponOrder($this->event, Coupon::factory()->eventShared(1000)->for($this->event)->create(), [
            ['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 45000],
            ['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000],
        ]),
        organizerCouponOrder($this->event, Coupon::factory()->organizer(800)->for($this->event)->create(), [
            ['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 45000],
        ]),
        organizerCouponOrder($this->event, Coupon::factory()->fixed(3000)->state(['funding' => 'event_shared'])->for($this->event)->create(), [
            ['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000],
        ]),
    ];

    foreach ($orders as $order) {
        app(RecordSale::class)->handle($order);
        expectOrganizerCouponBalanced($order);
    }

    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()])->save();
    OrderItem::query()->where('type', OrderItemType::Package)->get()->each(fn (OrderItem $item) => app(SettlePackage::class)->handle($item));

    // Cada fotógrafo del paquete recibe su parte; la plataforma, al menos
    // la de siempre.
    $package = $orders[0]->items()->where('type', OrderItemType::Package)->sole();
    $full = Revenue::fullPriceSplits([45000, 15000], 1200, 800);

    expect(LedgerEntry::query()->where('order_item_id', $package->id)->where('beneficiary_type', 'photographer')->whereNotNull('beneficiary_id')->count())->toBe(2)
        ->and((int) LedgerEntry::query()->where('order_item_id', $package->id)->where('beneficiary_type', 'platform')->sum('amount'))
        ->toBeGreaterThanOrEqual($full[0]['platform'])
        ->and(app(GetFinances::class)->handle()['book']['difference'])->toBe(0);
});
