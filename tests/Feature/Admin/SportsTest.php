<?php

use App\Enums\Role;
use App\Models\Event;
use App\Models\Sport;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->admin = User::factory()->create()->assignRole(Role::Admin));

test('admins see every sport with how many events use it', function () {
    $running = Sport::query()->where('slug', 'running')->sole();
    Event::factory()->count(2)->for($running)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.sports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sports')
            ->where('sports', fn ($sports) => collect($sports)->firstWhere('id', $running->id)['eventsCount'] === 2));
});

test('only admins manage sports', function (array $roles) {
    $user = User::factory()->create()->assignRole($roles);

    $this->actingAs($user)->get(route('admin.sports.index'))->assertForbidden();
    $this->actingAs($user)->post(route('admin.sports.store'), ['name' => 'Duatlón'])->assertForbidden();
})->with([
    'organizer' => [[Role::Athlete, Role::Organizer]],
    'photographer' => [[Role::Athlete, Role::Photographer]],
]);

test('an admin adds a sport and organizers can choose it', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.sports.store'), ['name' => '  Duatlón  '])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.sports.index'));

    $sport = Sport::query()->where('name', 'Duatlón')->sole();

    expect($sport->slug)->toBe('duatlon')
        ->and($sport->is_active)->toBeTrue();
});

test('a sport name cannot repeat, regardless of case', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.sports.store'), ['name' => 'fútbol'])
        ->assertSessionHasErrors('name');
});

test('renaming keeps the slug', function () {
    $sport = Sport::query()->where('slug', 'futbol')->sole();

    $this->actingAs($this->admin)
        ->patch(route('admin.sports.update', $sport), ['name' => 'Fútbol aficionado'])
        ->assertSessionHasNoErrors();

    $sport->refresh();

    expect($sport->name)->toBe('Fútbol aficionado')
        ->and($sport->slug)->toBe('futbol')
        ->and($sport->is_active)->toBeTrue();
});

test('a sport can keep its own name when it is saved', function () {
    $sport = Sport::query()->where('slug', 'patinaje')->sole();

    $this->actingAs($this->admin)
        ->patch(route('admin.sports.update', $sport), ['name' => 'Patinaje', 'is_active' => '0'])
        ->assertSessionHasNoErrors();

    expect($sport->fresh()->is_active)->toBeFalse();
});

test('a deactivated sport can be activated again', function () {
    $sport = Sport::factory()->inactive()->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.sports.update', $sport), ['name' => $sport->name, 'is_active' => '1'])
        ->assertSessionHasNoErrors();

    expect($sport->fresh()->is_active)->toBeTrue();
});
