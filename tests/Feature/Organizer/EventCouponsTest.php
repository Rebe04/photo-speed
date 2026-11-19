<?php

use App\Actions\Sales\RecordSale;
use App\Enums\CouponFunding;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Los cupones del organizador en su evento (§3.5, tarea 1.27b): crea el suyo
 * (hasta su comisión) y el compartido del evento (hasta el menor máximo que
 * aceptaron los fotógrafos), ve sus usos y lo que le costaron, y los
 * desactiva. Ninguno toca la parte de la plataforma, y solo el superadmin
 * crea los de la plataforma y envía el código personal por correo.
 */

beforeEach(function () {
    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->published([
        'photo_price' => 15000,
        'platform_fee_bps' => 1200,
        'organizer_fee_bps' => 800,
        'max_shared_discount_bps' => 2000,
    ])->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create(['photos_count' => 1, 'shared_discount_bps' => 1500]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function eventCouponForm(array $overrides = []): array
{
    return [
        'code' => '',
        'funding' => 'organizer',
        'discount_type' => 'percent',
        'percent' => '5',
        'starts_at' => '',
        'ends_at' => '',
        'max_uses' => '',
        'max_uses_per_buyer' => '1',
        'email' => '',
        'campaign' => '',
        ...$overrides,
    ];
}

test('the organizer opens the coupons of his event with the limits that apply', function () {
    Coupon::factory()->organizer(500)->for($this->event)->create(['code' => 'MIO5']);
    // Los del superadmin no salen aquí.
    Coupon::factory()->for($this->event)->create(['code' => 'PLATA']);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.coupons.index', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/coupons')
            ->has('coupons', 1)
            ->where('coupons.0.code', 'MIO5')
            ->where('coupons.0.funding', 'organizer')
            ->where('limits.organizerFeeBps', 800)
            ->where('limits.maxSharedBps', 2000)
            // El menor que aceptaron los fotógrafos con fotos.
            ->where('limits.sharedCapBps', 1500)
            ->where('limits.pendingPhotographers', 1));
});

test('only the organizer of the event manages its coupons, and not while it is a draft', function () {
    $other = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);

    $this->actingAs($other)->get(route('organizer.events.coupons.index', $this->event))->assertForbidden();
    $this->actingAs($other)->post(route('organizer.events.coupons.store', $this->event), eventCouponForm())->assertForbidden();

    $draft = Event::factory()->for($this->organizer, 'organizer')->withRules()->create();

    $this->actingAs($this->organizer)->get(route('organizer.events.coupons.index', $draft))->assertForbidden();
});

test('the organizer creates his coupon for his event', function () {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['code' => 'carrera 5', 'campaign' => 'Inscritos']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.coupons.index', $this->event));

    $coupon = Coupon::query()->sole();

    expect($coupon->only(['code', 'event_id', 'percent_bps', 'campaign', 'created_by', 'message']))->toBe([
        'code' => 'CARRERA5',
        'event_id' => $this->event->id,
        'percent_bps' => 500,
        'campaign' => 'Inscritos',
        'created_by' => $this->organizer->id,
        'message' => null,
    ])->and($coupon->funding)->toBe(CouponFunding::Organizer);
});

test('the coupon of the organizer goes up to his fee, and needs one', function () {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['percent' => '9']))
        ->assertSessionHasErrors(['percent' => 'Tu cupón llega hasta tu comisión, 8%.']);

    $this->event->rules->forceFill(['organizer_fee_bps' => 0])->save();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm())
        ->assertSessionHasErrors(['funding' => 'Con una comisión del 0% no hay nada que descontar de tu parte.']);

    expect(Coupon::query()->count())->toBe(0);
});

test('the shared coupon of the event goes up to the lowest maximum the photographers accepted', function () {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['funding' => 'event_shared', 'percent' => '20']))
        ->assertSessionHasErrors(['percent' => 'El compartido llega hasta 15%: el menor máximo que aceptaron los fotógrafos.']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['funding' => 'event_shared', 'percent' => '15']))
        ->assertSessionHasNoErrors();

    expect(Coupon::query()->sole()->funding)->toBe(CouponFunding::EventShared);
});

test('without a shared rule there is no shared coupon of the event', function () {
    $this->event->rules->forceFill(['max_shared_discount_bps' => null])->save();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['funding' => 'event_shared']))
        ->assertSessionHasErrors('funding');
});

test('the organizer cannot create coupons that the platform pays, nor send the personal code', function (string $funding) {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['funding' => $funding]))
        ->assertSessionHasErrors('funding');

    // Un código personal sí, pero sin mensaje ni correo: lo envía él.
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.coupons.store', $this->event), eventCouponForm(['email' => 'Ana@Example.com', 'message' => 'Hola', 'send' => true]))
        ->assertSessionHasNoErrors();

    $coupon = Coupon::query()->sole();

    expect($coupon->email)->toBe('ana@example.com')
        ->and($coupon->message)->toBeNull()
        ->and($coupon->sent_at)->toBeNull();

    $this->actingAs($this->organizer)->post(route('admin.coupons.send', $coupon))->assertForbidden();
})->with(['platform', 'shared']);

test('Admin → Cupones does not create the coupons of the organizer', function () {
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);

    $this->actingAs($super)
        ->post(route('admin.coupons.store'), [
            'funding' => 'organizer',
            'discount_type' => 'percent',
            'percent' => '5',
            'event_id' => $this->event->id,
            'max_uses_per_buyer' => '1',
        ])
        ->assertSessionHasErrors('funding');
});

test('the organizer disables and enables his coupons, and only his', function () {
    $coupon = Coupon::factory()->organizer()->for($this->event)->create(['code' => 'MIO5']);

    $this->actingAs($this->organizer)
        ->patch(route('organizer.events.coupons.update', [$this->event, $coupon]), ['active' => false])
        ->assertRedirect(route('organizer.events.coupons.index', $this->event));

    expect($coupon->refresh()->isDisabled())->toBeTrue();

    $this->actingAs($this->organizer)->patch(route('organizer.events.coupons.update', [$this->event, $coupon]), ['active' => true]);

    expect($coupon->refresh()->isDisabled())->toBeFalse();

    // Uno de la plataforma en su evento, o uno de otro evento: no existen para él.
    $platform = Coupon::factory()->for($this->event)->create();
    $elsewhere = Coupon::factory()->organizer()->for(Event::factory()->published())->create();

    $this->actingAs($this->organizer)->patch(route('organizer.events.coupons.update', [$this->event, $platform]), ['active' => false])->assertNotFound();
    $this->actingAs($this->organizer)->patch(route('organizer.events.coupons.update', [$this->event, $elsewhere]), ['active' => false])->assertNotFound();
});

test('the list shows the discount given and what it cost the organizer', function () {
    $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    $coupon = Coupon::factory()->organizer(500)->for($this->event)->create();
    $order = Order::factory()->for($this->event)->paid()->create(['coupon_id' => $coupon->id, 'subtotal' => 14250, 'discount' => 750]);
    $order->items()->create(['type' => 'photo', 'photo_id' => $photo->id, 'price' => 15000, 'discount' => 750]);
    app(RecordSale::class)->handle($order);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.coupons.index', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('coupons.0.uses', 1)
            ->where('coupons.0.discount', 750)
            ->where('coupons.0.cost', 726));
});

test('the checkout applies the coupon of the organizer up to what he earns in the order', function () {
    $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($photo)->create(['bib_number' => '42']);
    Coupon::factory()->fixed(10000)->state(['funding' => 'organizer'])->for($this->event)->create(['code' => 'DIEZMIL']);
    $buyer = User::factory()->create();

    $this->actingAs($buyer)->post(route('events.cart.store', $this->event), ['items' => [['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id]]]);
    $this->post(route('events.checkout.coupon.store', $this->event), ['coupon' => 'DIEZMIL'])->assertSessionHasNoErrors();

    $summary = $this->get(route('events.checkout.show', $this->event))
        // Lo que el organizador gana en la orden a precio completo, no $10.000.
        ->assertInertia(fn (Assert $page) => $page->where('coupon.discount', 1095));

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => $summary->viewData('page')['props']['quote']])
        ->assertSessionHasNoErrors();

    expect(Order::query()->sole()->only(['discount', 'subtotal', 'status']))
        ->toBe(['discount' => 1095, 'subtotal' => 13905, 'status' => OrderStatus::Pending]);
});

test('the checkout drops a coupon of the organizer that has nothing to discount', function () {
    $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    Coupon::factory()->organizer()->for($this->event)->create(['code' => 'MIO5']);
    $this->event->rules->forceFill(['organizer_fee_bps' => 0])->save();

    $this->post(route('events.cart.store', $this->event), ['items' => [['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id]]]);
    $this->post(route('events.checkout.coupon.store', $this->event), ['coupon' => 'MIO5']);

    $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('coupon', null)
            ->where('couponNotice', 'Ese código no tiene descuento para esta compra.'));

    expect(session()->has("checkout_coupon.{$this->event->id}"))->toBeFalse();
});
