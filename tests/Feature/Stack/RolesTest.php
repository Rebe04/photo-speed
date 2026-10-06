<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

test('a user can be assigned the admin role after seeding', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('admin');

    expect($user->fresh()->hasRole('admin'))->toBeTrue();
});
