<?php

use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\PriceCart;
use App\Actions\Payments\PayFreeOrder;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Coupon;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\PurchaseReady;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Cupones en el resumen de pago (§3.5, tarea 1.27): «¿Tienes un código?»,
 * validado en el servidor con límite de intentos, un descuento sobre el
 * total de la orden repartido entre sus ítems, el código personal revisado
 * al confirmar y la orden de $0 pagada sin pasarela.
 */

beforeEach(function () {
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
    $this->photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '42']);
});

/**
 * La foto suelta ($12.000). Con `$loose`, el paquete del dorsal 42
 * ($45.000) y esa otra foto suelta, que el paquete no incluye.
 *
 * @return list<array<string, mixed>>
 */
function couponCart(Photo $photo, ?Photo $loose = null): array
{
    if ($loose === null) {
        return [['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id]];
    }

    return [
        ['id' => 'package-42', 'type' => 'package', 'bib' => '42'],
        ['id' => "photo-{$loose->id}", 'type' => 'photo', 'photo' => $loose->id],
    ];
}

/**
 * Lleva el carrito al resumen y devuelve su respuesta.
 *
 * @param  list<array<string, mixed>>  $items
 */
function couponSummary(Event $event, array $items): TestResponse
{
    test()->post(route('events.cart.store', $event), ['items' => $items])
        ->assertRedirect(route('events.checkout.show', $event));

    return test()->get(route('events.checkout.show', $event));
}

/**
 * @return array<string, mixed>
 */
function couponProps(TestResponse $summary): array
{
    return $summary->viewData('page')['props'];
}

function applyCode(Event $event, string $code): TestResponse
{
    return test()->post(route('events.checkout.coupon.store', $event), ['coupon' => $code]);
}

test('a code that works takes its discount off the total of the summary', function () {
    Coupon::factory()->shared(500)->create(['code' => 'VERANO5']);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, ' verano 5 ')->assertRedirect(route('events.checkout.show', $this->event))->assertSessionHasNoErrors();

    $summary = $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/checkout/show')
            ->where('total', 12000)
            ->where('coupon', ['code' => 'VERANO5', 'discount' => 600, 'personal' => false])
            ->where('couponNotice', null));

    // El resumen que se confirma cambia con el código; el de la orden manual, no.
    expect(couponProps($summary)['quote'])->not->toBe(couponProps($summary)['cartQuote']);
});

test('the order keeps the discount on the total and shares it among its items by price', function () {
    $buyer = User::factory()->create();
    $coupon = Coupon::factory()->fixed(10000)->create(['code' => 'DIEZMIL']);
    $loose = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    $this->actingAs($buyer);
    couponSummary($this->event, couponCart($this->photo, $loose));
    applyCode($this->event, 'DIEZMIL');
    $summary = $this->get(route('events.checkout.show', $this->event));

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => couponProps($summary)['quote']])
        ->assertSessionHasNoErrors();

    $order = Order::query()->sole();

    // $45.000 + $12.000 − $10.000. El residuo del redondeo va al más caro.
    expect($order->only(['coupon_id', 'subtotal', 'discount', 'status']))->toBe([
        'coupon_id' => $coupon->id,
        'subtotal' => 47000,
        'discount' => 10000,
        'status' => OrderStatus::Pending,
    ])->and($order->items()->orderBy('id')->pluck('discount', 'price')->all())->toBe([45000 => 7895, 12000 => 2105])
        ->and(session()->has("checkout_coupon.{$this->event->id}"))->toBeFalse();

    // La orden muestra un solo descuento sobre el total, con su código.
    $this->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.discount', ['code' => 'DIEZMIL', 'amount' => 10000])
            ->where('order.subtotal', 47000));
});

test('a code that does not work is refused with the reason', function (string $case, string $message) {
    $other = Event::factory()->published()->create();
    $attributes = match ($case) {
        'disabled' => ['disabled_at' => now()],
        'other event' => ['event_id' => $other->id],
        'expired' => ['ends_at' => now()->subMinute()],
        'used up' => ['max_uses' => 1],
        default => [],
    };
    $coupon = Coupon::factory()->create(['code' => 'PRUEBA', ...$attributes]);

    if ($case === 'used up') {
        Order::factory()->for($this->event)->paid()->create(['coupon_id' => $coupon->id]);
    }

    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, $case === 'unknown' ? 'NOEXISTE' : 'prueba')
        ->assertSessionHasErrors(['coupon' => $message]);

    expect(session()->has("checkout_coupon.{$this->event->id}"))->toBeFalse();
})->with([
    ['unknown', 'Ese código no existe. Revisa cómo lo escribiste.'],
    ['disabled', 'Ese código ya no está activo.'],
    ['other event', 'Ese código no es de este evento.'],
    ['expired', 'Ese código ya venció.'],
    ['used up', 'A ese código ya no le quedan usos.'],
]);

test('a code for this event or for all of them works', function (bool $forThisEvent) {
    Coupon::factory()->create(['code' => 'EVENTO', 'event_id' => $forThisEvent ? $this->event->id : null]);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'EVENTO')->assertSessionHasNoErrors();
})->with([true, false]);

test('a code that has not started says from when it works', function () {
    Coupon::factory()->create(['code' => 'PRONTO', 'starts_at' => now()->addDay()]);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'PRONTO')->assertSessionHasErrors('coupon');

    expect(session('errors')->first('coupon'))->toStartWith('Ese código sirve desde el');
});

test('a pending order reserves a use while it has not expired', function () {
    $coupon = Coupon::factory()->create(['code' => 'UNO', 'max_uses' => 1]);
    Order::factory()->for($this->event)->create(['coupon_id' => $coupon->id]);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'UNO')->assertSessionHasErrors(['coupon' => 'A ese código ya no le quedan usos.']);

    // Sin pagar, la orden vence y el uso queda libre.
    $this->travel((int) config('photospeed.order_expiry_hours') + 1)->hours();

    applyCode($this->event, 'UNO')->assertSessionHasNoErrors();
});

test('an account uses a code only as many times as it allows', function () {
    $buyer = User::factory()->create();
    $coupon = Coupon::factory()->create(['code' => 'UNAVEZ', 'max_uses_per_buyer' => 1]);
    Order::factory()->for($this->event)->paid()->create(['buyer_id' => $buyer->id, 'coupon_id' => $coupon->id]);
    $this->actingAs($buyer);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'UNAVEZ')->assertSessionHasErrors(['coupon' => 'Ya usaste ese código.']);

    $coupon->forceFill(['max_uses_per_buyer' => 2])->save();

    applyCode($this->event, 'UNAVEZ')->assertSessionHasNoErrors();
});

test('an unpaid order of the account says why the code does not work yet', function () {
    $buyer = User::factory()->create();
    $coupon = Coupon::factory()->create(['code' => 'PENDIENTE']);
    Order::factory()->for($this->event)->create(['buyer_id' => $buyer->id, 'coupon_id' => $coupon->id]);
    $this->actingAs($buyer);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'PENDIENTE')->assertSessionHasErrors([
        'coupon' => 'Tienes una orden sin pagar con ese código: págala desde la página de la orden, o el código vuelve a servir cuando venza.',
    ]);
});

test('the manual order leaves no code in the session', function () {
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->actingAs(User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin));
    Coupon::factory()->create(['code' => 'SESION']);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'SESION');
    $props = couponProps($this->get(route('events.checkout.show', $this->event)));

    $this->post(route('events.checkout.manual', $this->event), [
        'email' => 'ana@example.com', 'method' => 'nequi', 'amount' => $props['total'], 'terms' => '1', 'quote' => $props['cartQuote'],
    ])->assertSessionHasNoErrors();

    expect(session()->has("checkout_coupon.{$this->event->id}"))->toBeFalse();
});

test('a refunded order gives its use back', function () {
    $buyer = User::factory()->create();
    $coupon = Coupon::factory()->create(['code' => 'DEVUELTO']);
    Order::factory()->for($this->event)->create(['buyer_id' => $buyer->id, 'coupon_id' => $coupon->id, 'status' => OrderStatus::Refunded]);
    $this->actingAs($buyer);
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'DEVUELTO')->assertSessionHasNoErrors();
});

test('with a session a personal code for another email is refused right away', function () {
    Coupon::factory()->create(['code' => 'ANA', 'email' => 'ana@example.com']);
    $this->actingAs(User::factory()->create(['email' => 'luis@example.com']));
    couponSummary($this->event, couponCart($this->photo));

    applyCode($this->event, 'ANA')->assertSessionHasErrors(['coupon' => 'Ese código es personal y no es para luis@example.com.']);
});

test('without a session a personal code is checked at confirmation, with the email of the purchase', function () {
    Coupon::factory()->create(['code' => 'ANA', 'email' => 'ana@example.com']);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'ANA')->assertSessionHasNoErrors();
    $summary = $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('coupon.personal', true));
    $users = User::query()->count();

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'luis@example.com', 'terms' => '1', 'quote' => couponProps($summary)['quote']])
        ->assertSessionHasErrors(['coupon' => 'Ese código es personal y no es para luis@example.com.']);

    // Nada quedó: ni la orden ni la cuenta del correo equivocado.
    expect(Order::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe($users);

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ANA@example.com', 'terms' => '1', 'quote' => couponProps($summary)['quote']])
        ->assertSessionHasNoErrors();

    expect(Order::query()->sole()->discount)->toBe(1200);
});

test('a code that stopped working after the summary is not charged without showing it', function () {
    $coupon = Coupon::factory()->create(['code' => 'HOY']);
    $this->actingAs(User::factory()->create());
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'HOY');
    $summary = $this->get(route('events.checkout.show', $this->event));
    $coupon->forceFill(['disabled_at' => now()])->save();

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => couponProps($summary)['quote']])
        ->assertRedirect(route('events.checkout.show', $this->event))
        ->assertSessionHasErrors(['coupon' => 'Ese código ya no está activo.']);

    expect(Order::query()->count())->toBe(0);

    // Ya sin el código, el resumen cobra el total.
    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('coupon', null)->where('total', 12000));
});

test('the summary drops a code that stopped working, with the reason', function () {
    $coupon = Coupon::factory()->create(['code' => 'CORTO']);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'CORTO');
    $coupon->forceFill(['ends_at' => now()->subMinute()])->save();

    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('coupon', null)
            ->where('couponNotice', 'Ese código ya venció.'));

    expect(session()->has("checkout_coupon.{$this->event->id}"))->toBeFalse();
});

test('the code can be removed from the summary', function () {
    Coupon::factory()->create(['code' => 'QUITAR']);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'QUITAR');

    $this->delete(route('events.checkout.coupon.destroy', $this->event))
        ->assertRedirect(route('events.checkout.show', $this->event));

    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('coupon', null));
});

test('a free order is paid without the gateway and the buyer gets their photos', function () {
    Notification::fake();
    $buyer = User::factory()->create();
    Coupon::factory()->free()->create(['code' => 'GRATIS']);
    $this->actingAs($buyer);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'GRATIS');
    $summary = $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('coupon.discount', 12000));

    $response = $this->post(route('events.checkout.confirm', $this->event), ['quote' => couponProps($summary)['quote']]);
    $order = Order::query()->sole();
    $response->assertRedirect(route('orders.show', $order));

    expect($order->only(['status', 'subtotal', 'discount', 'gateway', 'gateway_fee']))->toBe([
        'status' => OrderStatus::Paid,
        'subtotal' => 0,
        'discount' => 12000,
        'gateway' => PayFreeOrder::GATEWAY,
        'gateway_fee' => 0,
    ])->and($order->payments()->sole()->only(['gateway', 'status', 'amount']))->toBe([
        'gateway' => PayFreeOrder::GATEWAY,
        'status' => PaymentStatus::Approved,
        'amount' => 0,
    ])->and(Entitlement::query()->where('photo_id', $this->photo->id)->where('buyer_id', $buyer->id)->exists())->toBeTrue();

    Notification::assertSentTo($buyer, PurchaseReady::class);

    // La orden no ofrece pagar.
    $this->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.discount', ['code' => 'GRATIS', 'amount' => 12000])
            ->where('order.subtotal', 0)
            ->where('order.canPay', false));
});

test('a coupon that would leave almost nothing to pay charges the minimum or makes the order free', function (Closure $coupon, int $subtotal, OrderStatus $status) {
    $buyer = User::factory()->create();
    $coupon()->forceFill(['code' => 'CASITODO'])->save();
    $this->actingAs($buyer);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'CASITODO');
    $summary = $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('coupon.discount', 12000 - $subtotal));

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => couponProps($summary)['quote']])
        ->assertSessionHasNoErrors();

    expect(Order::query()->sole()->only(['subtotal', 'status']))->toBe(['subtotal' => $subtotal, 'status' => $status]);
})->with([
    // Compartido del 99 %: dejaría $120 y se pagan $2.000.
    'shared' => [fn () => Coupon::factory()->shared(9900)->create(), 2000, OrderStatus::Pending],
    // De la plataforma: dejaría $500 y queda gratis.
    'platform' => [fn () => Coupon::factory()->fixed(11500)->create(), 0, OrderStatus::Paid],
]);

test('two orders do not take the last use of a code', function () {
    $coupon = Coupon::factory()->create(['code' => 'ULTIMO', 'max_uses' => 1]);
    $cart = app(PriceCart::class)->handle($this->event, couponCart($this->photo), null);

    app(CreateOrder::class)->handle($this->event, $cart, User::factory()->create(), null, $coupon);

    expect(fn () => app(CreateOrder::class)->handle($this->event, $cart, User::factory()->create(), null, $coupon))
        ->toThrow(ValidationException::class, 'A ese código ya no le quedan usos.');
    expect(Order::query()->count())->toBe(1);
});

test('trying codes is limited to 30 times per hour from the same IP', function () {
    couponSummary($this->event, couponCart($this->photo));

    foreach (range(1, 30) as $attempt) {
        applyCode($this->event, "NOEXISTE{$attempt}")->assertSessionHasErrors(['coupon' => 'Ese código no existe. Revisa cómo lo escribiste.']);
    }

    applyCode($this->event, 'NOEXISTE31')->assertSessionHasErrors(['coupon' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.']);
});

test('the manual order of the super admin does not take a coupon', function () {
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->actingAs(User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin));
    Coupon::factory()->create(['code' => 'NOAPLICA']);
    couponSummary($this->event, couponCart($this->photo));
    applyCode($this->event, 'NOAPLICA');
    $props = couponProps($this->get(route('events.checkout.show', $this->event)));

    $this->post(route('events.checkout.manual', $this->event), [
        'email' => 'ana@example.com',
        'method' => 'nequi',
        'amount' => $props['total'],
        'terms' => '1',
        'quote' => $props['cartQuote'],
    ])->assertSessionHasNoErrors();

    expect(Order::query()->sole()->only(['coupon_id', 'discount', 'subtotal']))->toBe([
        'coupon_id' => null,
        'discount' => 0,
        'subtotal' => 12000,
    ]);
});
