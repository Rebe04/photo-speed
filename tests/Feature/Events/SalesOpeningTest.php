<?php

use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\PriceCart;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Enums\SalesOpening;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\SalesNotOpened;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Apertura de ventas (§3.1, tarea 1.33): inmediata (como siempre),
 * programada o manual. Antes de abrir solo se vende el paquete en preventa
 * y, sin preventa, la página del evento solo avisa que las fotos vienen.
 */

/**
 * Reglas válidas; el evento es el 15 de noviembre de 2026 a las 6:00 a. m.
 * y la subida cierra el 16 a medianoche.
 *
 * @return array<string, mixed>
 */
function openingRules(array $overrides = []): array
{
    return [
        'photo_price' => '12000',
        'package_price' => '45000',
        'organizer_fee_bps' => '500',
        'enrollment_mode' => 'open',
        'upload_deadline' => '2026-11-16',
        'sales_opening' => 'immediate',
        ...$overrides,
    ];
}

/**
 * Un evento publicado con esas reglas y una foto lista del dorsal 7.
 *
 * @param  array<string, mixed>  $rules
 * @return array{0: Event, 1: Photo}
 */
function openingEvent(array $rules = []): array
{
    $event = Event::factory()->published(['upload_deadline' => '2026-11-16 23:59:59', ...$rules])
        ->create(['event_date' => '2026-11-15', 'start_time' => '06:00', 'status' => EventStatus::Selling]);
    $photo = Photo::factory()->uploadedBy(EventPhotographer::factory()->for($event)->create())->ready()->create();
    BibDetection::factory()->for($photo)->create(['bib_number' => '7']);

    return [$event->fresh(), $photo];
}

function openingAt(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Bogota');
}

beforeEach(function () {
    $this->travelTo(openingAt('2026-11-15 10:00'));

    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
});

describe('the rules form', function () {
    beforeEach(function () {
        $this->travelTo(openingAt('2026-10-07 10:00'));
        $this->event = Event::factory()->for($this->organizer, 'organizer')
            ->create(['event_date' => '2026-11-15', 'start_time' => '06:00']);
    });

    test('without choosing, sales open as always', function () {
        $this->actingAs($this->organizer)
            ->put(route('organizer.events.rules.update', $this->event), openingRules())
            ->assertSessionHasNoErrors();

        $rules = $this->event->fresh()->rules;

        expect($rules->sales_opening)->toBe(SalesOpening::Immediate)
            ->and($rules->sales_start_at)->toBeNull()
            ->and($this->event->fresh()->salesOpen())->toBeTrue();
    });

    test('the organizer schedules the opening at a date and time', function () {
        $this->actingAs($this->organizer)
            ->put(route('organizer.events.rules.update', $this->event), openingRules([
                'sales_opening' => 'scheduled',
                'sales_start_at' => '2026-11-17T08:00',
            ]))
            ->assertSessionHasNoErrors();

        $event = $this->event->fresh();

        expect($event->rules->sales_opening)->toBe(SalesOpening::Scheduled)
            ->and($event->rules->sales_start_at->toIso8601String())->toBe('2026-11-17T08:00:00-05:00')
            ->and($event->salesOpen(openingAt('2026-11-17 07:59')))->toBeFalse()
            ->and($event->salesOpen(openingAt('2026-11-17 08:00')))->toBeTrue();

        $this->actingAs($this->organizer)
            ->get(route('organizer.events.rules.edit', $this->event))
            ->assertInertia(fn (Assert $page) => $page
                ->where('rules.salesOpening', 'scheduled')
                ->where('rules.salesStartAt', '2026-11-17T08:00')
                ->where('rules.salesOpeningLocked', false)
                ->where('salesOpening.mode', 'scheduled')
                ->where('salesOpening.opensAt', '2026-11-17T08:00:00-05:00')
                ->where('salesOpening.canOpen', false));
    });

    test('manual sales have no time until someone opens them, and drop the presale end', function () {
        $this->actingAs($this->organizer)
            ->put(route('organizer.events.rules.update', $this->event), openingRules([
                'sales_opening' => 'manual',
                'sales_start_at' => '2026-11-17T08:00',
                'presale_package_price' => '35000',
                'presale_ends_at' => '2026-11-15T20:00',
            ]))
            ->assertSessionHasNoErrors();

        $rules = $this->event->fresh()->rules;

        expect($rules->sales_opening)->toBe(SalesOpening::Manual)
            ->and($rules->sales_start_at)->toBeNull()
            ->and($rules->presale_ends_at)->toBeNull();
    });

    test('openings that do not fit are refused', function (array $overrides, string $message) {
        $this->actingAs($this->organizer)
            ->put(route('organizer.events.rules.update', $this->event), openingRules($overrides))
            ->assertSessionHasErrors(['sales_start_at' => $message]);
    })->with([
        'scheduled without a time' => [['sales_opening' => 'scheduled'], 'Elige cuándo abren las ventas.'],
        'in the past' => [['sales_opening' => 'scheduled', 'sales_start_at' => '2026-10-07T09:00'], 'La apertura programada tiene que ser en el futuro.'],
        'before the event starts' => [['sales_opening' => 'scheduled', 'sales_start_at' => '2026-11-15T05:59'], 'Las ventas no pueden abrir antes de que empiece el evento.'],
        'after sales end' => [['sales_opening' => 'scheduled', 'sales_start_at' => '2026-11-20T08:00', 'sales_end_at' => '2026-11-19'], 'Las ventas tienen que abrir antes del fin de ventas.'],
    ]);

    test('the opening can be after the upload closes', function () {
        $this->actingAs($this->organizer)
            ->put(route('organizer.events.rules.update', $this->event), openingRules([
                'sales_opening' => 'scheduled',
                'sales_start_at' => '2026-11-18T12:00',
            ]))
            ->assertSessionHasNoErrors();
    });

    test('once sales opened, how they open no longer changes', function () {
        $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), openingRules([
            'sales_opening' => 'scheduled',
            'sales_start_at' => '2026-11-17T08:00',
        ]));

        $this->travelTo(openingAt('2026-11-17 09:00'));

        $this->actingAs($this->organizer)
            ->put(route('organizer.events.rules.update', $this->event), openingRules(['sales_opening' => 'manual']))
            ->assertSessionHasNoErrors();

        $rules = $this->event->fresh()->rules;

        expect($rules->sales_opening)->toBe(SalesOpening::Scheduled)
            ->and($rules->sales_start_at->toIso8601String())->toBe('2026-11-17T08:00:00-05:00');
    });
});

test('before a scheduled opening only the presale package sells, and the presale ends at the opening', function () {
    [$event, $photo] = openingEvent([
        'presale_package_price' => 35000,
        'sales_opening' => SalesOpening::Scheduled,
        'sales_start_at' => '2026-11-17 08:00:00',
    ]);

    expect($event->salesOpen())->toBeFalse()
        ->and($event->showsPhotos())->toBeTrue()
        ->and($event->isPresaleOpen())->toBeTrue()
        // Después del cierre de la subida, hasta la apertura.
        ->and($event->presaleEndsAt()->toIso8601String())->toBe('2026-11-17T08:00:00-05:00')
        ->and($event->packagePriceAt(openingAt('2026-11-17 07:59')))->toBe(35000)
        ->and($event->packagePriceAt(openingAt('2026-11-17 08:00')))->toBe(45000);

    $cart = app(PriceCart::class)->handle($event, [
        ['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id],
        ['id' => 'package-7', 'type' => 'package', 'bib' => '7'],
    ], null);

    expect($cart->lines)->toHaveCount(1)
        ->and($cart->lines[0]->price)->toBe(35000)
        ->and($cart->removed[0]['reason'])->toBe('Las fotos sueltas se venden cuando abran las ventas.');
});

test('manual sales with a presale keep the presale open until someone opens them', function () {
    [$event] = openingEvent(['presale_package_price' => 35000, 'sales_opening' => SalesOpening::Manual]);

    $this->travelTo(openingAt('2026-11-20 10:00'));

    expect($event->isPresaleOpen())->toBeTrue()
        ->and($event->presaleEndsAt())->toBeNull()
        ->and($event->packagePriceAt())->toBe(35000);
});

test('without a presale nothing sells before the opening and the event page only shows the notice', function () {
    [$event, $photo] = openingEvent(['sales_opening' => SalesOpening::Manual]);

    expect($event->showsPhotos())->toBeFalse();

    $cart = app(PriceCart::class)->handle($event, [
        ['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id],
        ['id' => 'package-7', 'type' => 'package', 'bib' => '7'],
    ], null);

    expect($cart->lines)->toBeEmpty();

    $this->get(route('events.show', $event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.showsPhotos', false)
            ->where('event.salesOpen', false)
            ->where('event.salesOpensAt', null));

    $this->get(route('events.results', ['event' => $event, 'bib' => '7']))->assertRedirect(route('events.show', $event));
    $this->get(route('events.unidentified', $event))->assertRedirect(route('events.show', $event));
});

test('an order before the opening is refused unless it is only the presale package', function () {
    [$event] = openingEvent(['sales_opening' => SalesOpening::Manual]);
    $buyer = User::factory()->create();
    $priced = app(PriceCart::class)->handle($event, [['id' => 'package-7', 'type' => 'package', 'bib' => '7']], null);

    expect(fn () => app(CreateOrder::class)->handle($event, $priced, $buyer, null))
        ->toThrow(ValidationException::class, 'Las ventas de este evento todavía no abren.');
});

describe('opening the sales', function () {
    test('the organizer opens manual sales after confirming, and it is logged', function () {
        Log::spy();
        [$event] = openingEvent(['presale_package_price' => 35000, 'sales_opening' => SalesOpening::Manual]);
        $event->forceFill(['organizer_id' => $this->organizer->id])->save();

        $this->actingAs($this->organizer)
            ->post(route('organizer.events.sales.open', $event))
            ->assertSessionHasNoErrors();

        $event = $event->fresh();

        expect($event->salesOpen())->toBeTrue()
            ->and($event->rules->sales_start_at->toIso8601String())->toBe('2026-11-15T10:00:00-05:00')
            ->and($event->isPresaleOpen(openingAt('2026-11-15 10:00:01')))->toBeFalse()
            ->and($event->salesOpeningLocked())->toBeTrue();

        Log::shouldHaveReceived('notice')->with('Event sales opened.', ['event_id' => $event->id, 'user_id' => $this->organizer->id, 'mode' => 'manual']);

        // Ya abiertas, no se abren otra vez.
        $this->actingAs($this->organizer)->post(route('organizer.events.sales.open', $event))->assertForbidden();
    });

    test('a scheduled opening can be brought forward', function () {
        [$event] = openingEvent(['sales_opening' => SalesOpening::Scheduled, 'sales_start_at' => '2026-11-17 08:00:00']);
        $event->forceFill(['organizer_id' => $this->organizer->id])->save();

        $this->actingAs($this->organizer)->post(route('organizer.events.sales.open', $event))->assertSessionHasNoErrors();

        expect($event->fresh()->rules->sales_start_at->toIso8601String())->toBe('2026-11-15T10:00:00-05:00');
    });

    test('the admin can open them too', function () {
        [$event] = openingEvent(['sales_opening' => SalesOpening::Manual]);
        $admin = User::factory()->create()->assignRole(Role::Admin);

        $this->actingAs($admin)->post(route('admin.sales.events.open', $event))->assertSessionHasNoErrors();

        expect($event->fresh()->salesOpen())->toBeTrue();
    });

    test('nobody opens immediate sales, nor another organizer', function () {
        [$immediate] = openingEvent();
        $immediate->forceFill(['organizer_id' => $this->organizer->id])->save();
        [$manual] = openingEvent(['sales_opening' => SalesOpening::Manual]);

        $this->actingAs($this->organizer)->post(route('organizer.events.sales.open', $immediate))->assertForbidden();
        $this->actingAs($this->organizer)->post(route('organizer.events.sales.open', $manual))->assertForbidden();

        expect($manual->fresh()->salesOpen())->toBeFalse();
    });
});

test('the organizer is reminded once when the upload closes with manual sales still closed', function () {
    Notification::fake();
    [$event] = openingEvent(['sales_opening' => SalesOpening::Manual]);
    [$opened] = openingEvent(['sales_opening' => SalesOpening::Manual, 'sales_start_at' => '2026-11-15 09:00:00']);

    $this->artisan('sales:remind-opening')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo(openingAt('2026-11-17 00:30'));

    $this->artisan('sales:remind-opening')->assertSuccessful();
    $this->artisan('sales:remind-opening')->assertSuccessful();

    Notification::assertSentToTimes($event->organizer, SalesNotOpened::class, 1);
    Notification::assertNotSentTo($opened->organizer, SalesNotOpened::class);
});
