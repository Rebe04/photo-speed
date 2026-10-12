<?php

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\PlatformSetting;
use App\Models\User;

/**
 * Precio mínimo de los eventos (§3.1, §12 decisión 21): sale de la comisión
 * mínima del admin y de la comisión de la plataforma del evento.
 *
 * @return array<string, mixed>
 */
function minimumPriceRules(array $overrides = []): array
{
    return [
        'photo_price' => '12000',
        'package_price' => '45000',
        'organizer_fee_bps' => '500',
        'enrollment_mode' => 'open',
        'upload_deadline' => '2026-11-18',
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 7));

    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create(['event_date' => '2026-11-15']);
});

test('prices under the minimum are refused', function (array $overrides, string $field, string $message) {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), minimumPriceRules($overrides))
        ->assertSessionHasErrors([$field => $message]);

    expect($this->event->rules()->exists())->toBeFalse();
})->with([
    'photo' => [['photo_price' => '9900'], 'photo_price', 'La foto suelta cuesta al menos $10.000.'],
    'package' => [['package_price' => '29900'], 'package_price', 'El paquete cuesta al menos $30.000.'],
    'presale package' => [['presale_package_price' => '29900'], 'presale_package_price', 'El precio de preventa es de al menos $30.000.'],
]);

test('prices at the minimum are accepted', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), minimumPriceRules([
            'photo_price' => '10000',
            'package_price' => '35000',
            'presale_package_price' => '30000',
        ]))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh()->rules->presale_package_price)->toBe(30000);
});

test('the minimum follows the minimum fee and the platform fee of the admin', function () {
    PlatformSetting::current()->update(['platform_fee_bps' => 2000, 'min_photo_fee' => 3000]);

    expect($this->event->fresh()->minimumPrices())->toBe(['photo' => 15000, 'package' => 22500]);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), minimumPriceRules(['photo_price' => '14900']))
        ->assertSessionHasErrors(['photo_price' => 'La foto suelta cuesta al menos $15.000.']);
});

test('a published event keeps its prices under a raised minimum, but cannot lower them', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->published()->create(['event_date' => '2026-11-15']);
    PlatformSetting::current()->update(['min_photo_fee' => 3000]);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $event), minimumPriceRules())
        ->assertSessionHasNoErrors();

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $event), minimumPriceRules(['photo_price' => '11000']))
        ->assertSessionHasErrors(['photo_price' => 'La foto suelta cuesta al menos $12.000.']);

    expect($event->fresh()->rules->photo_price)->toBe(12000);
});

test('a draft cannot be published with prices under a minimum raised after saving them', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->withRules()->create([
        'event_date' => '2026-11-15',
        'cover_credit' => 'Ana Foto',
    ]);
    $event->forceFill(['cover_path' => 'events/1/cover/abc'])->save();

    PlatformSetting::current()->update(['min_photo_fee' => 3000]);

    expect($event->fresh()->missingForPublication())->toBe(['prices']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.publish', $event))
        ->assertSessionHasErrors(['prices' => 'Los precios están por debajo del mínimo de la plataforma. Actualízalos en las reglas.']);

    expect($event->fresh()->status)->toBe(EventStatus::Draft);
});
