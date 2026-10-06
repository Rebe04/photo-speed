<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role as RoleModel;

test('the default roles exist after migrating', function () {
    $roles = RoleModel::pluck('name')->sort()->values()->all();

    expect($roles)->toBe(collect(Role::cases())->map->value->sort()->values()->all());
});

test('the role middleware only lets users with that role through', function () {
    Route::middleware(['web', 'auth', 'role:admin'])->get('/_test/admin-only', fn () => 'ok');

    $admin = User::factory()->create()->assignRole(Role::Admin);
    $athlete = User::factory()->create()->assignRole(Role::Athlete);

    $this->actingAs($admin)->get('/_test/admin-only')->assertOk();
    $this->actingAs($athlete)->get('/_test/admin-only')->assertForbidden();
});

test('the user roles are shared with every inertia page', function () {
    $user = User::factory()->create()->assignRole(Role::Athlete, Role::Photographer);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.roles', ['athlete', 'photographer']),
        );
});

test('guests share an empty list of roles', function () {
    $this->get(route('register'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.roles', []));
});
