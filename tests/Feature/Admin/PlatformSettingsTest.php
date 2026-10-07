<?php

use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
});

test('the migration leaves the initial fees', function () {
    $settings = PlatformSetting::current();

    expect(PlatformSetting::query()->count())->toBe(1)
        ->and($settings->platform_fee_bps)->toBe(1500)
        ->and($settings->max_organizer_fee_bps)->toBe(800);
});

test('the admin sees the global fees', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings')
            ->where('settings', ['platformFeeBps' => 1500, 'maxOrganizerFeeBps' => 800]));
});

test('the admin changes the global fees', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.settings.update'), ['platform_fee_bps' => '1250', 'max_organizer_fee_bps' => '1000'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.edit'));

    $settings = PlatformSetting::current();

    expect($settings->platform_fee_bps)->toBe(1250)
        ->and($settings->max_organizer_fee_bps)->toBe(1000);
});

test('invalid fees are refused', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->put(route('admin.settings.update'), $payload)
        ->assertSessionHasErrors($field);

    expect(PlatformSetting::current()->platform_fee_bps)->toBe(1500);
})->with([
    'missing platform fee' => [['platform_fee_bps' => '', 'max_organizer_fee_bps' => '800'], 'platform_fee_bps'],
    'negative fee' => [['platform_fee_bps' => '-1', 'max_organizer_fee_bps' => '800'], 'platform_fee_bps'],
    'decimal bps' => [['platform_fee_bps' => '1500.5', 'max_organizer_fee_bps' => '800'], 'platform_fee_bps'],
    'nothing left for photographers' => [['platform_fee_bps' => '6000', 'max_organizer_fee_bps' => '4000'], 'max_organizer_fee_bps'],
]);

test('only admins reach the fees', function (array $roles) {
    $user = User::factory()->create()->assignRole($roles);

    $this->actingAs($user)->get(route('admin.settings.edit'))->assertForbidden();
    $this->actingAs($user)
        ->put(route('admin.settings.update'), ['platform_fee_bps' => '0', 'max_organizer_fee_bps' => '0'])
        ->assertForbidden();

    expect(PlatformSetting::current()->platform_fee_bps)->toBe(1500);
})->with([
    'athlete' => [[Role::Athlete]],
    'organizer' => [[Role::Athlete, Role::Organizer]],
    'photographer' => [[Role::Athlete, Role::Photographer]],
]);
