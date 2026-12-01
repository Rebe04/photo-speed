<?php

use App\Enums\Role;
use App\Models\PlatformSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
});

function settingsForm(array $overrides = []): array
{
    return [
        'platform_fee_bps' => '1500',
        'max_organizer_fee_bps' => '800',
        'min_photo_fee' => '1500',
        'min_package_fee' => '4500',
        'balance_hold_days' => '8',
        'transfer_fee_bps' => '200',
        'transfer_fee_cap' => '8000',
        ...$overrides,
    ];
}

test('the migration leaves the initial fees', function () {
    $settings = PlatformSetting::current();

    expect(PlatformSetting::query()->count())->toBe(1)
        ->and($settings->platform_fee_bps)->toBe(1500)
        ->and($settings->max_organizer_fee_bps)->toBe(800)
        ->and($settings->min_photo_fee)->toBe(1500)
        ->and($settings->min_package_fee)->toBe(4500)
        ->and($settings->balance_hold_days)->toBe(8);
});

test('the admin sees the global fees', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings')
            ->where('settings', ['platformFeeBps' => 1500, 'maxOrganizerFeeBps' => 800, 'minPhotoFee' => 1500, 'minPackageFee' => 4500, 'balanceHoldDays' => 8, 'transferFeeBps' => 200, 'transferFeeCap' => 8000]));
});

test('the admin changes the global fees', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.settings.update'), settingsForm(['platform_fee_bps' => '1250', 'max_organizer_fee_bps' => '1000', 'min_photo_fee' => '2000', 'min_package_fee' => '6000', 'balance_hold_days' => '15', 'transfer_fee_bps' => '150', 'transfer_fee_cap' => '6000']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.settings.edit'));

    $settings = PlatformSetting::current();

    expect($settings->platform_fee_bps)->toBe(1250)
        ->and($settings->max_organizer_fee_bps)->toBe(1000)
        ->and($settings->min_photo_fee)->toBe(2000)
        ->and($settings->min_package_fee)->toBe(6000)
        ->and($settings->balance_hold_days)->toBe(15)
        ->and($settings->transfer_fee_bps)->toBe(150)
        ->and($settings->transfer_fee_cap)->toBe(6000);
});

test('invalid fees are refused', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->put(route('admin.settings.update'), settingsForm($payload))
        ->assertSessionHasErrors($field);

    expect(PlatformSetting::current()->platform_fee_bps)->toBe(1500);
})->with([
    'missing platform fee' => [['platform_fee_bps' => '', 'max_organizer_fee_bps' => '800'], 'platform_fee_bps'],
    'negative fee' => [['platform_fee_bps' => '-1', 'max_organizer_fee_bps' => '800'], 'platform_fee_bps'],
    'decimal bps' => [['platform_fee_bps' => '1500.5', 'max_organizer_fee_bps' => '800'], 'platform_fee_bps'],
    'nothing left for photographers' => [['platform_fee_bps' => '6000', 'max_organizer_fee_bps' => '4000'], 'max_organizer_fee_bps'],
    'missing minimum photo fee' => [['min_photo_fee' => ''], 'min_photo_fee'],
    'negative minimum package fee' => [['min_package_fee' => '-1'], 'min_package_fee'],
    'missing hold days' => [['balance_hold_days' => ''], 'balance_hold_days'],
    'negative hold days' => [['balance_hold_days' => '-1'], 'balance_hold_days'],
    'too many hold days' => [['balance_hold_days' => '121'], 'balance_hold_days'],
    'missing transfer cost' => [['transfer_fee_bps' => ''], 'transfer_fee_bps'],
    'transfer cost over 5%' => [['transfer_fee_bps' => '501'], 'transfer_fee_bps'],
    'transfer cost cap over $20.000' => [['transfer_fee_cap' => '20001'], 'transfer_fee_cap'],
    // Con 1%, una comisión mínima de $60.000 exige fotos de $6.000.000.
    'minimum price over the maximum' => [['platform_fee_bps' => '100', 'min_photo_fee' => '60000'], 'min_photo_fee'],
]);

test('the minimum price comes from the minimum fee and the platform fee, rounded up to hundreds', function (int $fee, int $bps, int $price) {
    expect(PlatformSetting::minimumPrice($fee, $bps))->toBe($price);
})->with([
    'initial photo fee' => [1500, 1500, 10000],
    'initial package fee' => [4500, 1500, 30000],
    'rounded up' => [1000, 1500, 6700],
    'lower platform fee' => [1500, 1200, 12500],
    'no minimum fee' => [0, 1500, 1000],
    'no platform fee' => [1500, 0, 1000],
    'never under $1.000' => [100, 1500, 1000],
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
