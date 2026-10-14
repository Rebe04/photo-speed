<?php

use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * La preventa del paquete (§3.1, tareas 1.6b y 1.15c): el organizador solo
 * decide si hay preventa y su precio. Abre con la primera foto lista del
 * evento y cierra con la subida.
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

test('the organizer only sets the presale price', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), presaleRules())
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->presale_package_price)->toBe(35000);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.rules.edit', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.presalePackagePrice', 35000)
            ->missing('rules.presaleStartsAt')
            ->missing('rules.presaleEndsAt'));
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
