<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('photographers see their sales dashboard with real figures', function () {
    $this->travelTo(now()->setDate(2026, 10, 6));

    $photographer = User::factory()->create()->assignRole([Role::Athlete, Role::Photographer]);

    $this->actingAs($photographer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('/demo/', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/dashboard')
            ->where('period', '2026-10')
            ->where('event', null)
            ->where('balances', ['pending' => 0, 'available' => 0, 'paid' => 0])
            ->where('month', ['sales' => 0, 'net' => 0, 'photos' => 0])
            ->where('sales', [])
            ->where('uploadUrl', null));
});

test('admins see the empty state of their panel', function (array $roles, string $panel) {
    $user = User::factory()->create()->assignRole($roles);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('panel', $panel));
})->with([
    'admin' => [[Role::Admin], 'admin'],
    'admin who also organizes' => [[Role::Admin, Role::Organizer], 'admin'],
]);

test('organizers land on their events', function () {
    $organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);

    $this->actingAs($organizer)
        ->get(route('dashboard'))
        ->assertRedirect(route('organizer.events.index'));
});

test('athletes and users without a role land on their purchases', function (array $roles) {
    $this->actingAs(User::factory()->create()->assignRole($roles))
        ->get(route('dashboard'))
        ->assertRedirect(route('purchases.index'));
})->with([
    'athlete' => [[Role::Athlete]],
    'no role' => [[]],
]);
