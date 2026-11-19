<?php

use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\PriceCart;
use App\Enums\EventStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Http\Controllers\PublicEvents\CheckoutController;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Support\GuestOrders;
use App\Support\SelfieMatch;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Del carrito a la orden (§4.3, tarea 1.13): el servidor valida el carrito
 * del navegador y le pone los precios, y la orden crea o vincula la cuenta
 * del comprador por su correo.
 */
beforeEach(function () {
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
});

/**
 * Una foto lista del evento con esos dorsales confirmados.
 */
function photoWithBib(EventPhotographer $enrollment, string ...$bibs): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();

    foreach ($bibs as $bib) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
    }

    return $photo;
}

/**
 * Una foto lista del evento con una cara de esa persona.
 */
function photoWithFace(EventPhotographer $enrollment, FacePerson $person): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id]);

    return $photo;
}

/**
 * Los ítems como los manda «Ir a pagar» (cart.tsx).
 *
 * @return array<string, mixed>
 */
function photoItem(Photo $photo): array
{
    return ['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id];
}

/**
 * @return array<string, mixed>
 */
function bibPackageItem(string $bib, ?string $id = null): array
{
    return ['id' => $id ?? "package-{$bib}", 'type' => 'package', 'bib' => $bib];
}

/**
 * @return array<string, mixed>
 */
function personPackageItem(FacePerson $person): array
{
    return ['id' => "package-person-{$person->id}", 'type' => 'package', 'person' => $person->id];
}

/**
 * Una búsqueda por selfie en la sesión que encontró a estas personas (1.12b).
 *
 * @param  list<FacePerson>  $people
 * @return array<string, mixed>
 */
function selfieSession(Event $event, array $people): array
{
    return [SelfieMatch::sessionKey($event->id) => ['people' => array_map(fn (FacePerson $person): int => $person->id, $people), 'faces' => []]];
}

/**
 * Lleva el carrito al resumen y devuelve su respuesta.
 *
 * @param  list<array<string, mixed>>  $items
 */
function checkout(Event $event, array $items): TestResponse
{
    test()->post(route('events.cart.store', $event), ['items' => $items])
        ->assertRedirect(route('events.checkout.show', $event));

    return test()->get(route('events.checkout.show', $event));
}

/**
 * El resumen que muestra la página, para confirmarlo.
 */
function quote(TestResponse $summary): string
{
    return $summary->viewData('page')['props']['quote'];
}

/**
 * Un evento con preventa y la subida abierta hasta mañana. La preventa abre
 * con su primera foto lista (§3.1, 1.15c).
 *
 * @param  array<string, mixed>  $rules
 */
function presaleEvent(array $rules = []): Event
{
    return Event::factory()->published([
        'presale_package_price' => 35000,
        'upload_deadline' => now()->addDay(),
        ...$rules,
    ])->create(['status' => EventStatus::Selling]);
}

test('the summary prices the cart on the server, whatever the browser had', function () {
    $photo = photoWithBib($this->enrollment, '42');
    photoWithBib($this->enrollment, '7');

    checkout($this->event, [
        [...photoItem($photo), 'price' => 1],
        bibPackageItem('7'),
    ])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/checkout/show')
            ->where('event.slug', $this->event->slug)
            ->where('lines.0.id', "photo-{$photo->id}")
            ->where('lines.0.type', 'photo')
            ->where('lines.0.price', 12000)
            ->where('lines.0.photo.id', $photo->id)
            ->where('lines.1.type', 'package')
            ->where('lines.1.bib', '7')
            ->where('lines.1.price', 45000)
            ->where('total', 57000)
            ->where('removed', [])
            ->where('buyerEmail', null));
});

test('during the presale only the package takes the presale price', function () {
    $event = presaleEvent();
    $enrollment = EventPhotographer::factory()->create(['event_id' => $event->id]);
    $photo = photoWithBib($enrollment, '42');
    photoWithBib($enrollment, '7');

    checkout($event, [photoItem($photo), bibPackageItem('7')])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.0.price', 12000)
            ->where('lines.1.price', 35000)
            ->where('total', 47000));
});

test('a bib package without photos is not sold, not even in the presale', function () {
    $event = presaleEvent();
    $enrollment = EventPhotographer::factory()->create(['event_id' => $event->id]);
    photoWithBib($enrollment, '42');

    expect($event->isPresaleOpen())->toBeTrue();

    checkout($event, [bibPackageItem('#0077')])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.id', 'package-#0077')
            ->where('removed.0.reason', 'Todavía no hay fotos con el dorsal 77.'));
});

test('the order keeps the photos each package covered when it was confirmed', function () {
    $covered = photoWithBib($this->enrollment, '7');
    photoWithBib($this->enrollment, '8');
    $summary = checkout($this->event, [bibPackageItem('7')]);

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertSessionHasNoErrors();

    expect(Order::query()->sole()->items()->sole()->photos()->pluck('photos.id')->all())->toBe([$covered->id]);
});

test('a package that ran out of photos after it was priced is not ordered', function () {
    $photo = photoWithBib($this->enrollment, '7');
    $cart = app(PriceCart::class)->handle($this->event, [bibPackageItem('7')], null);
    $photo->forceFill(['status' => PhotoStatus::Hidden])->save();

    expect(fn () => app(CreateOrder::class)->handle($this->event, $cart, null, 'ana@example.com'))
        ->toThrow(ValidationException::class, 'Tu carrito cambió. Revísalo antes de confirmar.');

    expect(Order::query()->exists())->toBeFalse()
        ->and(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();
});

test('photos that are not for sale leave the cart with the reason', function () {
    $otherEvent = EventPhotographer::factory()->create();
    $photos = [
        Photo::factory()->uploadedBy($otherEvent)->ready()->create(),
        Photo::factory()->uploadedBy($this->enrollment)->processed()->create(),
        Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['status' => PhotoStatus::Hidden]),
    ];

    checkout($this->event, array_map(photoItem(...), $photos))
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->has('removed', 3)
            ->where('removed.0.reason', 'Esta foto ya no está a la venta.'));
});

test('the loose photos a package in the cart includes leave the cart', function () {
    $covered = photoWithBib($this->enrollment, '42', '7');
    $suggested = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($suggested)->suggested()->create(['bib_number' => '42']);

    checkout($this->event, [photoItem($covered), photoItem($suggested), bibPackageItem('42')])
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 2)
            ->where('lines.0.id', "photo-{$suggested->id}")
            ->where('lines.1.bib', '42')
            ->where('removed.0.id', "photo-{$covered->id}")
            ->where('removed.0.reason', 'Ya viene en tu paquete.'));
});

test('what is repeated is charged once', function () {
    photoWithBib($this->enrollment, '612');

    checkout($this->event, [bibPackageItem('0612', 'package-a'), bibPackageItem('612', 'package-b')])
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 1)
            ->where('total', 45000)
            ->where('removed.0.id', 'package-b')
            ->where('removed.0.reason', 'Ya está en tu carrito.'));
});

test('what was removed leaves the session cart too', function () {
    $hidden = Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['status' => PhotoStatus::Hidden]);
    $photo = photoWithBib($this->enrollment);

    checkout($this->event, [photoItem($hidden), photoItem($photo)])->assertInertia(fn (Assert $page) => $page->has('removed', 1));

    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->has('lines', 1)->where('removed', []));
});

test('the face package is sold to the person of the selfie search of the session, with the photos it covers out of the cart', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $face = photoWithFace($this->enrollment, $person);
    $notCovered = photoWithFace($this->enrollment, FacePerson::factory()->for($this->event)->create());
    $this->withSession(selfieSession($this->event, [$person]));

    checkout($this->event, [photoItem($face), photoItem($notCovered), personPackageItem($person)])
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 2)
            ->where('lines.0.id', "photo-{$notCovered->id}")
            ->where('lines.1.person', $person->id)
            ->where('lines.1.bib', null)
            ->where('lines.1.price', 45000)
            ->where('removed.0.id', "photo-{$face->id}"));
});

test('the face package needs a selfie search in the session', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    photoWithFace($this->enrollment, $person);

    checkout($this->event, [personPackageItem($person)])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.person', $person->id)
            ->where('removed.0.reason', 'Tu búsqueda por selfie venció. Vuelve a buscarte con un selfie para comprar este paquete.'));
});

test('nobody buys the face package of someone else', function () {
    $mine = FacePerson::factory()->for($this->event)->create();
    $similar = FacePerson::factory()->for($this->event)->create();
    photoWithFace($this->enrollment, $mine);
    photoWithFace($this->enrollment, $similar);
    // La segunda persona de la búsqueda se parece, pero no es la suya.
    $this->withSession(selfieSession($this->event, [$mine, $similar]));

    checkout($this->event, [personPackageItem($similar)])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.reason', 'Este paquete no es de tu última búsqueda por selfie. Vuelve a buscarte con un selfie para comprarlo.'));
});

test('the face package of a person who got a bib becomes the package of that bib', function () {
    $person = FacePerson::factory()->for($this->event)->create(['bib_number' => '88']);
    photoWithBib($this->enrollment, '88');
    $this->withSession(selfieSession($this->event, [$person]));

    checkout($this->event, [personPackageItem($person), bibPackageItem('88')])
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 1)
            ->where('lines.0.bib', '88')
            ->where('lines.0.person', null)
            ->where('removed.0.reason', 'Ya está en tu carrito.'));
});

test('a face package without photos is not sold', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $this->withSession(selfieSession($this->event, [$person]));

    checkout($this->event, [personPackageItem($person)])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.reason', 'Este paquete ya no tiene fotos.'));
});

test('a guest confirms with their email: the account is created and the order waits for its payment', function () {
    $this->travelTo(now()->startOfSecond());
    $photo = photoWithBib($this->enrollment, '42');
    photoWithBib($this->enrollment, '7');
    $summary = checkout($this->event, [photoItem($photo), bibPackageItem('7')]);

    $response = $this->post(route('events.checkout.confirm', $this->event), [
        'email' => ' Juana.Perez@Example.com ',
        'terms' => '1',
        'quote' => quote($summary),
    ]);

    $order = Order::query()->sole();
    $buyer = $order->buyer;

    $response->assertRedirect(route('orders.show', $order))->assertSessionHasNoErrors();

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->event_id)->toBe($this->event->id)
        ->and($order->subtotal)->toBe(57000)
        ->and($order->buyer_email)->toBe('juana.perez@example.com')
        ->and($order->items->map(fn (OrderItem $item): array => [$item->type, $item->photo_id, $item->bib_number, $item->face_person_id, $item->price])->all())
        ->toBe([
            [OrderItemType::Photo, $photo->id, null, null, 12000],
            [OrderItemType::Package, null, '7', null, 45000],
        ])
        ->and($buyer->email)->toBe('juana.perez@example.com')
        ->and($buyer->name)->toBe('juana.perez')
        ->and($buyer->password)->toBeNull()
        ->and($buyer->hasRole(Role::Athlete))->toBeTrue()
        ->and($buyer->terms_version)->toBe(config('photospeed.terms_version'))
        ->and($buyer->terms_accepted_at->equalTo(now()))->toBeTrue()
        ->and(session("checkout.{$this->event->id}"))->toBeNull();

    $this->assertGuest();

    $this->get(route('orders.show', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/orders/show')
            ->where('order.id', $order->id)
            ->where('order.status', 'pending')
            ->where('order.subtotal', 57000)
            ->where('order.buyerEmail', 'juana.perez@example.com')
            ->has('order.lines', 2)
            ->where('order.lines.1.bib', '7'));
});

test('an email that already has an account buys with it, without logging in', function () {
    $owner = User::factory()->create(['email' => 'Ana@Example.com']);
    photoWithBib($this->enrollment, '7');
    $users = User::query()->count();
    $summary = checkout($this->event, [bibPackageItem('7')]);

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertSessionHasNoErrors();

    expect(User::query()->count())->toBe($users)
        ->and(Order::query()->sole()->buyer_id)->toBe($owner->id);

    $this->assertGuest();
});

test('with a session the order is for that account, without asking for the email', function () {
    $user = User::factory()->create();
    photoWithBib($this->enrollment, '7');
    $this->actingAs($user);
    $summary = checkout($this->event, [bibPackageItem('7')])
        ->assertInertia(fn (Assert $page) => $page->where('buyerEmail', $user->email));

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => quote($summary)])
        ->assertSessionHasNoErrors();

    expect(Order::query()->sole()->buyer_id)->toBe($user->id);

    $this->get(route('orders.show', Order::query()->sole()))->assertOk();
});

test('the person of the face package is stored in the order', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    photoWithFace($this->enrollment, $person);
    $this->withSession(selfieSession($this->event, [$person]));
    $summary = checkout($this->event, [personPackageItem($person)]);

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertSessionHasNoErrors();

    $item = OrderItem::query()->sole();

    expect($item->type)->toBe(OrderItemType::Package)
        ->and($item->face_person_id)->toBe($person->id)
        ->and($item->bib_number)->toBeNull();
});

test('without a session the email and the terms are required', function (array $payload, string $field) {
    photoWithBib($this->enrollment, '7');
    $users = User::query()->count();
    $summary = checkout($this->event, [bibPackageItem('7')]);

    $this->post(route('events.checkout.confirm', $this->event), [...$payload, 'quote' => quote($summary)])
        ->assertSessionHasErrors($field);

    expect(Order::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe($users);
})->with([
    'no email' => [['terms' => '1'], 'email'],
    'not an email' => [['email' => 'ana', 'terms' => '1'], 'email'],
    'terms not accepted' => [['email' => 'ana@example.com'], 'terms'],
]);

test('if the cart changed since the summary, it is shown again before charging', function () {
    $event = presaleEvent(['upload_deadline' => now()->addHour()]);
    photoWithBib(EventPhotographer::factory()->create(['event_id' => $event->id]), '7');
    $users = User::query()->count();
    $summary = checkout($event, [bibPackageItem('7')])
        ->assertInertia(fn (Assert $page) => $page->where('total', 35000));

    // La subida cerró con el resumen abierto, y con ella la preventa.
    $this->travelTo(now()->addHours(2));

    $this->post(route('events.checkout.confirm', $event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertRedirect(route('events.checkout.show', $event))
        ->assertSessionHasErrors(['quote' => 'Tu carrito cambió. Revísalo antes de confirmar.']);

    expect(Order::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe($users);
});

test('after the end of sales the summary says so and no order is created', function () {
    photoWithBib($this->enrollment, '7');
    $users = User::query()->count();
    $summary = checkout($this->event, [bibPackageItem('7')]);
    $this->event->rules->update(['sales_end_at' => now()->subMinute()]);

    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.salesEnded', true));

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertSessionHasErrors(['cart' => 'Las ventas de este evento cerraron.']);

    expect(Order::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe($users);
});

test('without a cart the summary goes back to the event', function () {
    $this->get(route('events.checkout.show', $this->event))->assertRedirect(route('events.show', $this->event));

    // Como error: el navegador conserva su carrito (cart.clear() es solo al crear la orden).
    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => 'x'])
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHasErrors(['cart' => 'Tu carrito está vacío.']);
});

test('a second confirmation of the same cart goes to the order the first one created', function () {
    photoWithBib($this->enrollment, '7');
    $summary = checkout($this->event, [bibPackageItem('7')]);
    $payload = ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)];

    $this->post(route('events.checkout.confirm', $this->event), $payload)->assertSessionHasNoErrors();
    $order = Order::query()->sole();

    $this->post(route('events.checkout.confirm', $this->event), $payload)
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHasNoErrors();

    // Pasado el doble clic, sin carrito vuelve al evento.
    $this->travel(CheckoutController::DOUBLE_CLICK_MINUTES + 1)->minutes();
    $this->post(route('events.checkout.confirm', $this->event), $payload)->assertSessionHasErrors('cart');

    expect(Order::query()->count())->toBe(1);
});

test('confirmations of the same session wait for each other', function () {
    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route): bool => $route->getName() === 'events.checkout.confirm');

    expect($route->locksFor())->toBe(10)->and($route->waitsFor())->toBe(10);
});

test('what was removed between the summary and the confirmation is shown with its reason', function () {
    $photo = photoWithBib($this->enrollment);
    $kept = photoWithBib($this->enrollment);
    $summary = checkout($this->event, [photoItem($photo), photoItem($kept)]);
    $photo->forceFill(['status' => PhotoStatus::Hidden])->save();

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertRedirect(route('events.checkout.show', $this->event))
        ->assertSessionHasErrors('quote');

    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 1)
            ->where('removed.0.id', "photo-{$photo->id}")
            ->where('removed.0.reason', 'Esta foto ya no está a la venta.'));

    expect(Order::query()->count())->toBe(0);
});

test('a cart with the wrong shape is refused', function (array $items) {
    $this->post(route('events.cart.store', $this->event), ['items' => $items])
        ->assertSessionHasErrors();

    expect(session("checkout.{$this->event->id}"))->toBeNull();
})->with([
    'empty' => [[]],
    'unknown type' => [[['id' => 'x', 'type' => 'coupon']]],
    'photo without id' => [[['id' => 'x', 'type' => 'photo']]],
    'package of a bib and a person' => [[['id' => 'x', 'type' => 'package', 'bib' => '7', 'person' => 3]]],
    'package of nobody' => [[['id' => 'x', 'type' => 'package']]],
    'repeated ids' => [[['id' => 'x', 'type' => 'photo', 'photo' => 1], ['id' => 'x', 'type' => 'photo', 'photo' => 2]]],
]);

test('a draft has no cart, summary or order', function () {
    $draft = Event::factory()->withRules()->create();

    $this->post(route('events.cart.store', $draft), ['items' => [bibPackageItem('7')]])->assertNotFound();
    $this->get(route('events.checkout.show', $draft))->assertNotFound();
    $this->post(route('events.checkout.confirm', $draft), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => 'x'])->assertNotFound();
});

test('confirming is limited to 60 times per hour from the same IP', function () {
    photoWithBib($this->enrollment, '7');

    foreach (range(1, 60) as $attempt) {
        $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'quote' => 'x']);
    }

    $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => 'x'])
        ->assertSessionHasErrors(['cart' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.']);
});

test('with a session the limit counts per account, not per IP', function () {
    foreach (range(1, 60) as $attempt) {
        $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'quote' => 'x']);
    }

    $user = User::factory()->create();

    foreach (range(1, 10) as $attempt) {
        $this->actingAs($user)
            ->post(route('events.checkout.confirm', $this->event), ['quote' => 'x'])
            ->assertSessionHasErrors(['cart' => 'Tu carrito está vacío.']);
    }

    $this->actingAs($user)
        ->post(route('events.checkout.confirm', $this->event), ['quote' => 'x'])
        ->assertSessionHasErrors(['cart' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.']);
});

test('an order is seen only by its buyer or by whoever created it in this browser', function () {
    $order = Order::factory()->create(['event_id' => $this->event->id]);

    $this->get(route('orders.show', $order))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertNotFound();
    $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk();

    auth()->logout();

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->get(route('orders.show', $order))
        ->assertOk();
});

test('a guest gets back to their order with the cookie after the session expires (1.26)', function () {
    photoWithBib($this->enrollment, '7');
    $summary = checkout($this->event, [bibPackageItem('7')]);

    $response = $this->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)]);
    $order = Order::query()->sole();

    $response->assertCookie(GuestOrders::COOKIE, json_encode([$order->id]));

    $this->flushSession();
    $this->get(route('orders.show', $order))->assertNotFound();

    $this->withCookie(GuestOrders::COOKIE, (string) json_encode([$order->id]))
        ->get(route('orders.show', $order))
        ->assertOk();

    $this->assertGuest();
});

test('the cookie keeps the latest guest orders and is not set with an account (1.26)', function () {
    $user = User::factory()->create();
    photoWithBib($this->enrollment, '7');
    $this->actingAs($user);
    $summary = checkout($this->event, [bibPackageItem('7')]);

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => quote($summary)])
        ->assertCookieMissing(GuestOrders::COOKIE);

    auth()->logout();
    $this->flushSession();
    $previous = Order::factory()->create(['event_id' => $this->event->id]);
    $summary = checkout($this->event, [bibPackageItem('7')]);

    $this->withCookie(GuestOrders::COOKIE, (string) json_encode([$previous->id]))
        ->post(route('events.checkout.confirm', $this->event), ['email' => 'ana@example.com', 'terms' => '1', 'quote' => quote($summary)])
        ->assertCookie(GuestOrders::COOKIE, json_encode([$previous->id, Order::query()->latest('id')->value('id')]));
});

test('a forged cookie opens no order (1.26)', function () {
    $order = Order::factory()->create(['event_id' => $this->event->id]);

    $this->withUnencryptedCookie(GuestOrders::COOKIE, (string) json_encode([$order->id]))
        ->get(route('orders.show', $order))
        ->assertNotFound();

    $this->withCookie(GuestOrders::COOKIE, 'not json')
        ->get(route('orders.show', $order))
        ->assertNotFound();
});

test('an account with orders is not deleted from the app', function () {
    $user = User::factory()->create();
    Order::factory()->create(['buyer_id' => $user->id, 'event_id' => $this->event->id]);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors(['password' => 'Tu cuenta tiene compras o fotos. Escríbenos a soporte para eliminarla.']);

    expect($user->fresh())->not->toBeNull();
});
