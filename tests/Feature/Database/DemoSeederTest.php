<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;

test('the demo seeder refuses to run outside the local environment', function () {
    $this->seed(DemoSeeder::class);
})->throws(LogicException::class, 'DemoSeeder solo corre en local.');

test('the database seeder creates no demo data outside the local environment', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(0);
});

test('the demo seeder creates one account per role in local', function () {
    app()['env'] = 'local';

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(User::count())->toBe(3)
        ->and(User::firstWhere('email', 'fotografo@example.com')->hasRole(Role::Photographer))->toBeTrue()
        ->and(User::firstWhere('email', 'organizador@example.com')->hasRole(Role::Organizer))->toBeTrue()
        ->and(User::firstWhere('email', 'test@example.com')->getRoleNames()->all())->toBe([Role::Athlete->value]);
});
