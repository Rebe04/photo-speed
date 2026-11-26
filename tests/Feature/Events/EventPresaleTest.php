<?php

use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * La preventa del paquete (§3.1, tareas 1.6b, 1.15c y 1.21): el organizador
 * decide si hay preventa, su precio y, si quiere, la hora en que cierra.
 * Abre con la primera foto lista del evento y cierra a esa hora o, sin
 * hora, con la subida.
 */

/**
 * Reglas válidas con preventa; el evento es el 15 de noviembre de 2026 a
 * las 6:00 a. m. y la subida cierra el 16 a medianoche.
 *
 * @return array<string, mixed>
 */
function presaleRules(array $overrides = []): array
{
    return [
        'photo_price' => '12000',
        'package_price' => '45000',
        'presale_package_price' => '35000',
        'organizer_fee_bps' => '500',
        'enrollment_mode' => 'open',
        'upload_deadline' => '2026-11-16',
        ...$overrides,
    ];
}

function bogota(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Bogota');
}

function presalePhoto(Event $event, PhotoStatus $status = PhotoStatus::Ready): Photo
{
    $enrollment = EventPhotographer::factory()->for($event)->create();

    return Photo::factory()->uploadedBy($enrollment)->create(['status' => $status]);
}

beforeEach(function () {
    $this->travelTo(bogota('2026-10-07 10:00'));

    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')
        ->create(['event_date' => '2026-11-15', 'start_time' => '06:00']);
});

test('the organizer sets the presale price and, optionally, when it closes', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules())
        ->assertSessionHasNoErrors();

    $rules = $this->event->fresh()->rules;

    expect($rules->presale_package_price)->toBe(35000)
        ->and($rules->presale_ends_at)->toBeNull();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.presalePackagePrice', 35000)
            ->where('rules.presaleEndsAt', null)
            ->missing('rules.presaleStartsAt'));

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_ends_at' => '2026-11-15T20:00']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->presale_ends_at->toIso8601String())->toBe('2026-11-15T20:00:00-05:00');

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.presaleEndsAt', '2026-11-15T20:00'));
});

test('the presale can close any moment from the start of the event to the upload deadline', function (string $endsAt) {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_ends_at' => $endsAt]))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->presale_ends_at->format('Y-m-d\TH:i'))->toBe($endsAt);
})->with([
    'at the start of the event' => '2026-11-15T06:00',
    'the night of the event' => '2026-11-15T20:00',
    'the last minute of the upload' => '2026-11-16T23:59',
]);

test('without its own end time the presale closes at the exact upload time', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['upload_deadline_time' => '18:00']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->presaleEndsAt()->toIso8601String())->toBe('2026-11-16T18:00:00-05:00');
});

test('a presale end time outside that range is refused', function (array $overrides, string $message) {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules($overrides))
        ->assertSessionHasErrors(['presale_ends_at' => $message]);

    expect($this->event->fresh()->rules)->toBeNull();
})->with([
    'before the start of the event' => [['presale_ends_at' => '2026-11-15T05:59'], 'La preventa no puede cerrar antes de que empiece el evento.'],
    'after the upload deadline' => [['presale_ends_at' => '2026-11-17T00:00'], 'La preventa no puede cerrar después del cierre de la subida.'],
    'after a closer upload deadline' => [['presale_ends_at' => '2026-11-16T08:00', 'upload_deadline' => '2026-11-15'], 'La preventa no puede cerrar después del cierre de la subida.'],
    'after the exact upload time' => [['presale_ends_at' => '2026-11-16T18:01', 'upload_deadline_time' => '18:00'], 'La preventa no puede cerrar después del cierre de la subida.'],
    'not a date and time' => [['presale_ends_at' => '2026-11-15'], 'El campo cierre de la preventa debe coincidir con el formato Y-m-d\TH:i.'],
]);

test('without a presale price the end time is not kept', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules([
            'presale_package_price' => '',
            'presale_ends_at' => '2026-11-14T08:00',
        ]))
        ->assertSessionHasNoErrors();

    $event = $this->event->fresh();

    expect($event->rules->presale_ends_at)->toBeNull()
        ->and($event->presaleEndsAt())->toBeNull();
});

test('the package price switches exactly at the presale end time', function () {
    $this->actingAs($this->organizer)->put(
        route('organizer.events.rules.update', $this->event),
        presaleRules(['presale_ends_at' => '2026-11-15T20:00']),
    );
    $event = $this->event->fresh();
    $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
    presalePhoto($event);

    // Los fotógrafos siguen subiendo hasta el 16 a medianoche.
    expect($event->presaleEndsAt()->toIso8601String())->toBe('2026-11-15T20:00:00-05:00')
        ->and($event->uploadClosesAt()->toIso8601String())->toBe('2026-11-16T23:59:59-05:00')
        ->and($event->packagePriceAt(bogota('2026-11-15 19:59:59')))->toBe(35000)
        ->and($event->isPresaleOpen(bogota('2026-11-15 20:00')))->toBeFalse()
        ->and($event->packagePriceAt(bogota('2026-11-15 20:00')))->toBe(45000)
        ->and($event->acceptsUploadsAt(bogota('2026-11-15 20:00')))->toBeTrue();
});

test('the presale never outlasts the upload, even if the upload deadline moves before it', function () {
    $this->actingAs($this->organizer)->put(
        route('organizer.events.rules.update', $this->event),
        presaleRules(['presale_ends_at' => '2026-11-16T20:00']),
    );
    $event = $this->event->fresh();

    // Una fecha límite de subida que se movió por fuera del formulario.
    $event->rules->update(['upload_deadline' => bogota('2026-11-15')->endOfDay()]);
    $event->refresh();

    expect($event->presaleEndsAt()->toIso8601String())->toBe('2026-11-15T23:59:59-05:00');
});

test('the photographer sees when the presale closes', function () {
    $this->actingAs($this->organizer)->put(
        route('organizer.events.rules.update', $this->event),
        presaleRules(['presale_ends_at' => '2026-11-15T20:00']),
    );
    $this->event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();

    $photographer = PhotographerProfile::factory()->verified()->create()->user
        ->assignRole([Role::Athlete, Role::Photographer]);

    $this->actingAs($photographer)
        ->get(route('photographer.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.presalePackagePrice', 35000)
            ->where('rules.presaleEndsAt', '2026-11-15T20:00:00-05:00'));
});

test('the presale is optional', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_package_price' => '']))
        ->assertSessionHasNoErrors();

    $event = $this->event->fresh();
    $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
    presalePhoto($event);

    expect($event->rules->presale_package_price)->toBeNull()
        ->and($event->hasPresale())->toBeFalse()
        ->and($event->isPresaleOpen())->toBeFalse()
        ->and($event->packagePriceAt())->toBe(45000);
});

test('the presale opens with the first ready photo of the event and closes with the upload', function () {
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), presaleRules());
    $event = $this->event->fresh();

    // En borrador no hay preventa.
    presalePhoto($event);
    expect($event->isPresaleOpen())->toBeFalse();

    $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
    $event->photos()->delete();

    // Publicado, pero sin fotos listas: el paquete va a su precio normal.
    presalePhoto($event, PhotoStatus::Processed);

    expect($event->isPresaleOpen())->toBeFalse()
        ->and($event->packagePriceAt())->toBe(45000);

    // Con la primera foto lista abre, y cierra con la subida.
    presalePhoto($event);

    expect($event->isPresaleOpen())->toBeTrue()
        ->and($event->presaleEndsAt()->toIso8601String())->toBe('2026-11-16T23:59:59-05:00')
        ->and($event->packagePriceAt())->toBe(35000)
        ->and($event->packagePriceAt(bogota('2026-11-16 23:59')))->toBe(35000)
        ->and($event->packagePriceAt(bogota('2026-11-17 00:00')))->toBe(45000);
});

test('invalid presale prices are refused', function (array $overrides, string $field, string $message) {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules($overrides))
        ->assertSessionHasErrors([$field => $message]);

    expect($this->event->fresh()->rules)->toBeNull();
})->with([
    'not below the package' => [['presale_package_price' => '45000'], 'presale_package_price', 'El precio de preventa tiene que ser menor que el del paquete.'],
    'below a single photo' => [['presale_package_price' => '11999'], 'presale_package_price', 'El precio de preventa no puede ser menor que el de una foto suelta.'],
]);

test('the presale price can change after it opens; it is not locked', function () {
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), presaleRules());
    $this->event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
    presalePhoto($this->event);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules(['presale_package_price' => '30000']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->packagePriceAt())->toBe(30000);
});
