<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('admins can view horizon', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue();
});

test('regular users cannot view horizon', function () {
    $user = User::factory()->create();

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});

test('guests cannot view horizon', function () {
    expect(Gate::allows('viewHorizon'))->toBeFalse();
});
