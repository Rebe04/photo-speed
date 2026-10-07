<?php

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\Sport;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function organizer(): User
{
    return User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
}

/**
 * @return array<string, mixed>
 */
function eventForm(array $overrides = []): array
{
    return [
        'name' => 'Media Maratón del Meta',
        'sport_id' => Sport::query()->where('slug', 'running')->value('id'),
        'event_date' => '2026-11-15',
        'start_time' => '06:30',
        'city' => 'Villavicencio, Meta',
        'venue' => 'Parque Los Fundadores',
        'has_minors' => '0',
        ...$overrides,
    ];
}

beforeEach(fn () => $this->travelTo(now()->setDate(2026, 10, 7)));

test('the initial sports list comes with the migrations', function () {
    expect(Sport::query()->pluck('slug')->all())->toContain('running', 'ciclismo-de-ruta', 'triatlon', 'otro');
});

test('organizers see only their own events', function () {
    $organizer = organizer();
    $mine = Event::factory()->for($organizer, 'organizer')->create(['name' => 'Mi carrera']);
    Event::factory()->create(['name' => 'Carrera ajena']);

    $this->actingAs($organizer)
        ->get(route('organizer.events.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/index')
            ->has('events', 1)
            ->where('events.0.id', $mine->id)
            ->where('events.0.status', 'draft')
            ->where('events.0.cover', null));
});

test('only approved organizers reach the events section', function (array $roles) {
    $this->actingAs(User::factory()->create()->assignRole($roles))
        ->get(route('organizer.events.index'))
        ->assertForbidden();
})->with([
    'athlete' => [[Role::Athlete]],
    'photographer' => [[Role::Athlete, Role::Photographer]],
    'admin' => [[Role::Admin]],
]);

test('guests are sent to log in', function () {
    $this->get(route('organizer.events.create'))->assertRedirect(route('login'));
});

test('the create form offers only active sports', function () {
    $inactive = Sport::factory()->inactive()->create(['name' => 'Polo acuático']);

    $this->actingAs(organizer())
        ->get(route('organizer.events.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/create')
            ->where('sports', fn ($sports) => collect($sports)->pluck('id')->doesntContain($inactive->id)
                && collect($sports)->pluck('name')->contains('Running')));
});

test('creating an event leaves a draft with its slug', function () {
    $organizer = organizer();

    $this->actingAs($organizer)
        ->post(route('organizer.events.store'), eventForm(['has_minors' => 'on']))
        ->assertSessionHasNoErrors();

    $event = $organizer->events()->sole();

    expect($event->status)->toBe(EventStatus::Draft)
        ->and($event->slug)->toBe('media-maraton-del-meta-2026')
        ->and($event->event_date->toDateString())->toBe('2026-11-15')
        ->and($event->startsAt()->toIso8601String())->toBe('2026-11-15T06:30:00-05:00')
        ->and($event->has_minors)->toBeTrue()
        ->and($event->published_at)->toBeNull();
});

test('after creating, the organizer lands on the edit page', function () {
    $organizer = organizer();

    $response = $this->actingAs($organizer)->post(route('organizer.events.store'), eventForm());

    $response->assertRedirect(route('organizer.events.edit', $organizer->events()->sole()));
});

test('the event date is from tomorrow on', function (string $date) {
    $this->actingAs(organizer())
        ->post(route('organizer.events.store'), eventForm(['event_date' => $date]))
        ->assertSessionHasErrors(['event_date' => __('The event date must be from tomorrow on.')]);
})->with([
    'past' => ['2026-10-04'],
    'today' => ['2026-10-07'],
]);

test('an event that already happened keeps its date when edited', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->create(['event_date' => '2026-10-04']);

    $this->actingAs($organizer)
        ->put(route('organizer.events.update', $event), eventForm(['event_date' => '2026-10-04']))
        ->assertSessionHasNoErrors();
});

test('the event cannot move to or before the enrollment deadline', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')
        ->withRules(['enrollment_deadline' => '2026-11-10 23:59:59'])
        ->create(['event_date' => '2026-11-15']);

    $this->actingAs($organizer)
        ->put(route('organizer.events.update', $event), eventForm(['event_date' => '2026-11-10']))
        ->assertSessionHasErrors(['event_date' => __('The event must be after the enrollment deadline (:date). Change it in the rules first.', ['date' => '10/11/2026'])]);

    $this->actingAs($organizer)
        ->put(route('organizer.events.update', $event), eventForm(['event_date' => '2026-11-11']))
        ->assertSessionHasNoErrors();
});

test('the event data is validated', function (array $overrides, string $field) {
    $this->actingAs(organizer())
        ->post(route('organizer.events.store'), eventForm($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'no name' => [['name' => ''], 'name'],
    'name too long' => [['name' => str_repeat('a', 121)], 'name'],
    'unknown sport' => [['sport_id' => 999999], 'sport_id'],
    'bad date' => [['event_date' => '15/11/2026'], 'event_date'],
    'no start time' => [['start_time' => ''], 'start_time'],
    'bad start time' => [['start_time' => '25:00'], 'start_time'],
    'no city' => [['city' => ''], 'city'],
    'no venue' => [['venue' => ''], 'venue'],
]);

test('an inactive sport cannot be chosen for a new event', function () {
    $inactive = Sport::factory()->inactive()->create();

    $this->actingAs(organizer())
        ->post(route('organizer.events.store'), eventForm(['sport_id' => $inactive->id]))
        ->assertSessionHasErrors('sport_id');
});

test('an event keeps its sport after the admin deactivates it', function () {
    $organizer = organizer();
    $sport = Sport::factory()->inactive()->create();
    $event = Event::factory()->for($organizer, 'organizer')->for($sport)->create();

    $this->actingAs($organizer)
        ->get(route('organizer.events.edit', $event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sports', fn ($sports) => collect($sports)->pluck('id')->contains($sport->id)));

    $this->actingAs($organizer)
        ->patch(route('organizer.events.update', $event), eventForm(['sport_id' => $sport->id]))
        ->assertSessionHasNoErrors();

    expect($event->fresh()->sport_id)->toBe($sport->id);
});

test('the edit page shows what is missing to publish', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->create(['slug' => 'carrera-2026']);

    $this->actingAs($organizer)
        ->get(route('organizer.events.edit', $event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/edit')
            ->where('event.id', $event->id)
            ->where('event.publicUrl', url('/eventos/carrera-2026'))
            ->where('event.missingForPublication', ['cover', 'cover_credit', 'rules'])
            ->where('event.can', ['publish' => true, 'delete' => true]));
});

test('in draft, the slug follows the name and the date', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->create(['slug' => 'nombre-viejo-2026']);

    $this->actingAs($organizer)
        ->patch(route('organizer.events.update', $event), eventForm(['name' => 'Clásica del Llano', 'event_date' => '2027-02-01']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.edit', $event));

    expect($event->fresh()->slug)->toBe('clasica-del-llano-2027');
});

test('once published, the slug no longer changes but the rest can be edited', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->published()->create(['slug' => 'media-maraton-del-meta-2026']);

    $this->actingAs($organizer)
        ->patch(route('organizer.events.update', $event), eventForm(['name' => 'Otro nombre', 'venue' => 'Malecón']))
        ->assertSessionHasNoErrors();

    $event->refresh();

    expect($event->slug)->toBe('media-maraton-del-meta-2026')
        ->and($event->name)->toBe('Otro nombre')
        ->and($event->venue)->toBe('Malecón')
        ->and($event->status)->toBe(EventStatus::Published);
});

test('the cover credit is saved with the form', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->create();

    $this->actingAs($organizer)
        ->patch(route('organizer.events.update', $event), eventForm(['cover_credit' => '  Esteban Benítez ']))
        ->assertSessionHasNoErrors();

    expect($event->fresh()->cover_credit)->toBe('Esteban Benítez');
});

test('organizers cannot see or touch events of others', function (string $method, string $route) {
    $event = Event::factory()->create();

    $this->actingAs(organizer())
        ->{$method}(route($route, $event), $method === 'get' ? [] : eventForm())
        ->assertForbidden();
})->with([
    'edit' => ['get', 'organizer.events.edit'],
    'update' => ['patch', 'organizer.events.update'],
    'publish' => ['post', 'organizer.events.publish'],
    'delete' => ['delete', 'organizer.events.destroy'],
]);

test('publishing needs a processed cover, its credit and the rules', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->create();

    $this->actingAs($organizer)
        ->post(route('organizer.events.publish', $event))
        ->assertSessionHasErrors(['cover', 'cover_credit', 'rules']);

    expect($event->fresh()->status)->toBe(EventStatus::Draft);
});

test('events created before the start time existed need it to publish', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->withCover()->withRules()->create(['start_time' => null]);

    $this->actingAs($organizer)
        ->post(route('organizer.events.publish', $event))
        ->assertSessionHasErrors(['start_time' => __('Add the start time of the event.')])
        ->assertSessionDoesntHaveErrors(['cover', 'cover_credit', 'rules']);

    $this->actingAs($organizer)
        ->get(route('organizer.events.edit', $event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.startTime', null)
            ->where('event.missingForPublication', ['start_time']));
});

test('publishing with a cover but no credit asks for the credit only', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->withCover()->withRules()->create(['cover_credit' => null]);

    $this->actingAs($organizer)
        ->post(route('organizer.events.publish', $event))
        ->assertSessionHasErrors('cover_credit')
        ->assertSessionDoesntHaveErrors(['cover', 'rules']);
});

test('a ready draft gets published', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->withCover()->withRules()->create();

    $this->actingAs($organizer)
        ->post(route('organizer.events.publish', $event))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.edit', $event));

    $event->refresh();

    expect($event->status)->toBe(EventStatus::Published)
        ->and($event->published_at)->not->toBeNull();
});

test('a published event cannot be published again or deleted', function () {
    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->published()->create();

    $this->actingAs($organizer)->post(route('organizer.events.publish', $event))->assertForbidden();
    $this->actingAs($organizer)->delete(route('organizer.events.destroy', $event))->assertForbidden();

    $this->actingAs($organizer)
        ->get(route('organizer.events.edit', $event))
        ->assertInertia(fn (Assert $page) => $page->where('event.can', ['publish' => false, 'delete' => false]));

    expect(Event::query()->whereKey($event->id)->exists())->toBeTrue();
});

test('deleting a draft also removes its cover files', function () {
    Storage::fake(Media::diskName());

    $organizer = organizer();
    $event = Event::factory()->for($organizer, 'organizer')->create();
    Media::disk()->put("events/{$event->id}/cover/abc-720.webp", 'webp');

    $this->actingAs($organizer)
        ->delete(route('organizer.events.destroy', $event))
        ->assertRedirect(route('organizer.events.index'));

    expect(Event::query()->whereKey($event->id)->exists())->toBeFalse();
    Storage::disk(Media::diskName())->assertMissing("events/{$event->id}/cover/abc-720.webp");
});
