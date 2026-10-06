<?php

use App\Enums\Role;
use App\Models\User;

test('it gives the admin role to an existing user', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->artisan('app:make-admin', ['email' => 'ana@example.com'])
        ->expectsOutputToContain('ana@example.com')
        ->assertSuccessful();

    expect($user->fresh()->hasRole(Role::Admin))->toBeTrue();
});

test('it fails when the user does not exist', function () {
    $this->artisan('app:make-admin', ['email' => 'nadie@example.com'])
        ->assertFailed();
});
