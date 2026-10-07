<?php

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Reglas válidas con preventa; el evento es el 15 de noviembre de 2026 a
 * las 6:00 a. m. y la subida cierra el 15 a medianoche.
 *
 * @return array<string, mixed>
 */
function presaleRules(array $overrides = []): array
{
    return [
        'photo_price' => '12000',
        'package_price' => '45000',
        'presale_package_price' => '35000',
        'presale_starts_at' => '',
        'presale_ends_at' => '2026-11-15T20:00',
        'organizer_fee_bps' => '500',
        'enrollment_mode' => 'open',
        'upload_deadline' => '2026-11-15',
        ...$overrides,
    ];
}

function bogota(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Bogota');
}

beforeEach(function () {
    $this->travelTo(bogota('2026-10-07 10:00'));

    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')
        ->create(['event_date' => '2026-11-15', 'start_time' => '06:00']);
});

test('the organizer saves a presale period with date and time in Colombia', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_starts_at' => '2026-10-20T08:00']))
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    expect($rules->presale_package_price)->toBe(35000)
        ->and($rules->presale_starts_at->toIso8601String())->toBe('2026-10-20T08:00:00-05:00')
        ->and($rules->presale_ends_at->toIso8601String())->toBe('2026-11-15T20:00:00-05:00');

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.startsAt', '2026-11-15T06:00:00-05:00')
            ->where('rules.presalePackagePrice', 35000)
            ->where('rules.presaleStartsAt', '2026-10-20T08:00')
            ->where('rules.presaleEndsAt', '2026-11-15T20:00'));
});

test('the presale is optional', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules([
            'presale_package_price' => '',
            'presale_starts_at' => '2026-10-20T08:00',
        ]))
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    // Sin precio de preventa no queda periodo guardado.
    expect($rules->presale_package_price)->toBeNull()
        ->and($rules->presale_starts_at)->toBeNull()
        ->and($rules->presale_ends_at)->toBeNull()
        ->and($this->event->fresh()->packagePriceAt())->toBe(45000);
});

test('without its own dates the presale opens at publication and closes when the event starts', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_ends_at' => '']))
        ->assertSessionHasNoErrors();

    $event = $this->event->fresh();

    // En borrador no hay preventa: todavía no se publica.
    expect($event->presaleStartsAt())->toBeNull()
        ->and($event->isPresaleOpen())->toBeFalse();

    $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();

    expect($event->presaleStartsAt()->toIso8601String())->toBe('2026-10-07T10:00:00-05:00')
        ->and($event->presaleEndsAt()->toIso8601String())->toBe('2026-11-15T06:00:00-05:00')
        ->and($event->packagePriceAt())->toBe(35000)
        ->and($event->packagePriceAt(bogota('2026-11-15 05:59')))->toBe(35000)
        ->and($event->packagePriceAt(bogota('2026-11-15 06:00')))->toBe(45000);
});

test('the presale price applies only inside its period', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_starts_at' => '2026-10-20T08:00']))
        ->assertSessionHasNoErrors();

    $event = $this->event->fresh();
    $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();

    expect($event->packagePriceAt(bogota('2026-10-20 07:59')))->toBe(45000)
        ->and($event->packagePriceAt(bogota('2026-10-20 08:00')))->toBe(35000)
        ->and($event->packagePriceAt(bogota('2026-11-15 19:59')))->toBe(35000)
        ->and($event->packagePriceAt(bogota('2026-11-15 20:00')))->toBe(45000);
});

test('invalid presales are refused', function (array $overrides, string $field, ?string $message = null) {
    $response = $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules($overrides));

    $message === null
        ? $response->assertSessionHasErrors($field)
        : $response->assertSessionHasErrors([$field => $message]);

    expect($this->event->fresh()->rules)->toBeNull();
})->with([
    'not below the package' => [['presale_package_price' => '45000'], 'presale_package_price', 'El precio de preventa tiene que ser menor que el del paquete.'],
    'below a single photo' => [['presale_package_price' => '11999'], 'presale_package_price', 'El precio de preventa no puede ser menor que el de una foto suelta.'],
    'bad start' => [['presale_starts_at' => '2026-10-20'], 'presale_starts_at'],
    'bad end' => [['presale_ends_at' => '15/11/2026 20:00'], 'presale_ends_at'],
    'ending before it starts' => [['presale_starts_at' => '2026-11-15T20:00'], 'presale_ends_at', 'La preventa tiene que cerrar después de abrir.'],
    'opening after the event starts without an end' => [['presale_starts_at' => '2026-11-15T07:00', 'presale_ends_at' => ''], 'presale_ends_at', 'Sin cierre, la preventa cierra a la hora de inicio del evento. Ábrela antes.'],
    'ending after the upload deadline' => [['presale_ends_at' => '2026-11-16T00:00'], 'presale_ends_at', 'La preventa tiene que cerrar a más tardar el día límite de subida.'],
]);

test('the presale can end at the last minute of the upload deadline', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_ends_at' => '2026-11-15T23:59']))
        ->assertSessionHasNoErrors();
});

test('an event without start time needs an explicit presale end', function () {
    $this->event->forceFill(['start_time' => null])->save();

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_ends_at' => '']))
        ->assertSessionHasErrors(['presale_ends_at' => 'Define cuándo cierra la preventa, o la hora de inicio del evento.']);
});

test('the presale can change after it opens; it is not locked', function () {
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), presaleRules());
    $this->event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_package_price' => '30000']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->packagePriceAt())->toBe(30000);
});
