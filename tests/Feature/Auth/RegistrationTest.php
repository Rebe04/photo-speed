<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

function registrationData(array $overrides = []): array
{
    return [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => 'athlete',
        'terms' => '1',
        ...$overrides,
    ];
}

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('registration screen preselects the athlete account type by default', function () {
    $this->get(route('register'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('defaultAccountType', 'athlete'),
        );
});

test('registration screen preselects the photographer account type from the url', function () {
    $this->get(route('register', ['como' => 'fotografo']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/register')
            ->where('defaultAccountType', 'photographer'),
        );
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), registrationData());

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('athletes only get the athlete role', function () {
    $this->post(route('register.store'), registrationData());

    $user = User::where('email', 'test@example.com')->firstOrFail();

    expect($user->getRoleNames()->all())->toBe(['athlete']);
});

test('photographers get both the athlete and the photographer roles', function () {
    $this->post(route('register.store'), registrationData(['account_type' => 'photographer']));

    $user = User::where('email', 'test@example.com')->firstOrFail();

    expect($user->hasAllRoles([Role::Athlete, Role::Photographer]))->toBeTrue()
        ->and($user->roles)->toHaveCount(2)
        // La casilla es la misma: acepta también los términos para fotógrafos (§2.1).
        ->and($user->photographer_terms_version)->toBe(config('photospeed.terms_version'))
        ->and($user->photographer_terms_accepted_at)->not->toBeNull();
});

test('athletes do not accept the terms for photographers when they sign up', function () {
    $this->post(route('register.store'), registrationData());

    expect(User::where('email', 'test@example.com')->firstOrFail()->photographer_terms_version)->toBeNull();
});

test('users cannot sign up with a role that is not self assignable', function (?string $accountType) {
    $response = $this->post(route('register.store'), registrationData(['account_type' => $accountType]));

    $response->assertSessionHasErrors('account_type');
    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'organizer' => 'organizer',
    'admin' => 'admin',
    'unknown' => 'superuser',
    'missing' => null,
]);

test('the account type error is shown in spanish', function () {
    $this->post(route('register.store'), registrationData(['account_type' => 'organizer']))
        ->assertSessionHasErrors([
            'account_type' => 'El valor seleccionado en tipo de cuenta no es válido.',
        ]);
});

test('registering accepts the current terms and keeps their version', function () {
    $this->travelTo(now()->setDate(2026, 10, 20)->setTime(9, 30));

    $this->post(route('register.store'), registrationData());

    $user = User::where('email', 'test@example.com')->firstOrFail();

    expect($user->terms_version)->toBe(config('photospeed.terms_version'))
        ->and($user->terms_accepted_at->toDateTimeString())->toBe('2026-10-20 09:30:00');
});

test('users cannot register without accepting the terms', function (?string $terms) {
    $this->post(route('register.store'), registrationData(['terms' => $terms]))
        ->assertSessionHasErrors(['terms' => 'Acepta los términos para continuar.']);

    $this->assertGuest();
    expect(User::count())->toBe(0);
})->with([
    'missing' => null,
    'not accepted' => '0',
]);
