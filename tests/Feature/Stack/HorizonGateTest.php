<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('admins can view horizon', function () {
    $admin = User::factory()->create()->assignRole('admin');

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue();
});

test('regular users cannot view horizon', function () {
    $user = User::factory()->create();

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});

test('guests cannot view horizon', function () {
    expect(Gate::allows('viewHorizon'))->toBeFalse();
});
