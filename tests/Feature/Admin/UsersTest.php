<?php

use App\Actions\Auth\SendLoginLink;
use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use App\Notifications\AccountDisabled;
use App\Notifications\AccountEnabled;
use App\Notifications\LoginLinkNotice;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Usuarios en el admin (tarea 1.25): la lista, la ficha, el soporte y las
 * cuentas deshabilitadas, que no pueden entrar.
 */

beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Admin'])->assignRole(Role::Admin);
});

test('only admins reach the users module', function () {
    $organizer = User::factory()->create()->assignRole(Role::Organizer);
    $user = User::factory()->create();

    $this->actingAs($organizer)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($organizer)->get(route('admin.users.show', $user))->assertForbidden();
    $this->actingAs($organizer)->post(route('admin.users.password-reset', $user))->assertForbidden();
    $this->actingAs($organizer)->post(route('admin.users.disable', $user), ['reason' => 'x'])->assertForbidden();

    expect($user->fresh()->isDisabled())->toBeFalse();
});

test('the list shows the newest first and filters by text, role and status', function () {
    $ana = User::factory()->create(['name' => 'Ana Gómez', 'email' => 'ana@example.com', 'phone' => '3001234567', 'created_at' => now()->subDays(3)])
        ->assignRole([Role::Athlete, Role::Photographer]);
    $beto = User::factory()->unverified()->create(['name' => 'Beto Ruiz', 'created_at' => now()->subDays(2)])->assignRole(Role::Athlete);
    $carla = User::factory()->create(['name' => 'Carla', 'document_number' => '1122334455', 'disabled_at' => now(), 'created_at' => now()->subDay()])->assignRole(Role::Organizer);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/index')
            ->where('total', 4)
            ->where('users.0.name', 'Admin')
            ->where('users.1.id', $carla->id)
            ->where('users.1.disabled', true)
            ->where('users.2.id', $beto->id)
            ->where('users.2.emailVerified', false)
            ->where('users.3.roles', ['athlete', 'photographer']));

    $ids = fn (array $query) => collect($this->actingAs($this->admin)->get(route('admin.users.index', $query))
        ->viewData('page')['props']['users'])->pluck('id')->all();

    expect($ids(['q' => 'GÓMEZ']))->toBe([$ana->id])
        ->and($ids(['q' => 'ana@example']))->toBe([$ana->id])
        ->and($ids(['q' => '300 123']))->toBe([$ana->id])
        ->and($ids(['q' => '11223344']))->toBe([$carla->id])
        ->and($ids(['role' => 'photographer']))->toBe([$ana->id])
        ->and($ids(['role' => 'organizer']))->toBe([$carla->id])
        ->and($ids(['status' => 'unverified']))->toBe([$beto->id])
        ->and($ids(['status' => 'disabled']))->toBe([$carla->id])
        ->and($ids(['role' => 'all', 'status' => 'nope']))->toHaveCount(4);
});

test('the detail shows the account, its activity and what the admin can do', function () {
    $user = User::factory()->create(['phone' => '3001234567'])->assignRole([Role::Athlete, Role::Photographer]);
    Order::factory()->paid()->for($user, 'buyer')->count(2)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $user))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/show')
            ->where('user.email', $user->email)
            ->where('user.phone', '3001234567')
            ->where('user.hasPassword', true)
            ->where('user.twoFactor', false)
            ->where('user.disabled', null)
            ->where('photographer.status', 'draft')
            ->where('organizer', null)
            ->where('orders.total', 2)
            ->has('orders.latest', 2)
            ->where('hasBalance', true)
            ->where('can.support', true)
            ->where('can.disable', true));
});

test('the admin cannot disable their own account or another admin', function () {
    $otherAdmin = User::factory()->create()->assignRole(Role::Admin);

    foreach ([$this->admin, $otherAdmin] as $target) {
        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $target))
            ->assertInertia(fn (Assert $page) => $page->where('can.disable', false));

        $this->actingAs($this->admin)
            ->post(route('admin.users.disable', $target), ['reason' => 'Prueba'])
            ->assertForbidden();
    }

    expect($otherAdmin->fresh()->isDisabled())->toBeFalse();
});

test('the admin sends the password reset link, never sets the password', function () {
    Notification::fake();
    $user = User::factory()->create();
    $password = $user->password;

    $this->actingAs($this->admin)
        ->post(route('admin.users.password-reset', $user))
        ->assertRedirect(route('admin.users.show', $user));

    // El segundo, enseguida, lo frena el límite del broker de contraseñas.
    $this->actingAs($this->admin)->post(route('admin.users.password-reset', $user));

    Notification::assertSentToTimes($user, QueuedResetPassword::class, 1);
    expect($user->fresh()->password)->toBe($password);
});

test('the verification email is sent again only to unverified accounts', function () {
    Notification::fake();
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create();

    $this->actingAs($this->admin)->post(route('admin.users.verification', $unverified))->assertRedirect();
    $this->actingAs($this->admin)->post(route('admin.users.verification', $verified))->assertRedirect();

    Notification::assertSentTo($unverified, QueuedVerifyEmail::class);
    Notification::assertNotSentTo($verified, QueuedVerifyEmail::class);
});

test('the admin turns off two-factor authentication for a lost phone', function () {
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($this->admin)
        ->delete(route('admin.users.two-factor.destroy', $user))
        ->assertRedirect(route('admin.users.show', $user));

    $user->refresh();

    expect($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_confirmed_at)->toBeNull()
        ->and($user->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('disabling needs a reason, keeps who did it and emails the user', function () {
    Notification::fake();
    $user = User::factory()->create()->assignRole(Role::Photographer);

    $this->actingAs($this->admin)
        ->post(route('admin.users.disable', $user), ['reason' => ' '])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->admin)
        ->post(route('admin.users.disable', $user), ['reason' => 'Subió fotos de otro fotógrafo.'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.users.show', $user));

    $user->refresh();

    expect($user->isDisabled())->toBeTrue()
        ->and($user->disabled_reason)->toBe('Subió fotos de otro fotógrafo.')
        ->and($user->disabled_by)->toBe($this->admin->id);

    Notification::assertSentTo($user, AccountDisabled::class, function (AccountDisabled $notification) use ($user) {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Tu cuenta fue deshabilitada'
            && in_array('Motivo: Subió fotos de otro fotógrafo.', $mail->introLines, true);
    });

    $this->actingAs($this->admin)
        ->get(route('admin.users.show', $user))
        ->assertInertia(fn (Assert $page) => $page
            ->where('user.disabled.reason', 'Subió fotos de otro fotógrafo.')
            ->where('user.disabled.by', 'Admin'));
});

test('a disabled account loses its session and cannot sign in again', function () {
    User::factory()->create(['email' => 'ana@example.com', 'disabled_at' => now(), 'disabled_reason' => 'Política de uso']);
    $user = User::query()->where('email', 'ana@example.com')->firstOrFail();

    $this->actingAs($user)
        ->get(route('purchases.index'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'Tu cuenta está deshabilitada. Escríbenos a soporte si crees que es un error.']);

    $this->assertGuest();

    $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'password']);
    $this->get(route('purchases.index'))->assertRedirect(route('login'));

    $this->assertGuest();
});

test('a disabled account gets no sign-in link', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ana@example.com', 'disabled_at' => now()]);

    app(SendLoginLink::class)->handle('ana@example.com');

    Notification::assertNotSentTo($user, LoginLinkNotice::class);
});

test('enabling lets the user in again and emails them', function () {
    Notification::fake();
    $user = User::factory()->create(['disabled_at' => now(), 'disabled_reason' => 'Política de uso', 'disabled_by' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->post(route('admin.users.enable', $user))
        ->assertRedirect(route('admin.users.show', $user));

    $user->refresh();

    expect($user->isDisabled())->toBeFalse()
        ->and($user->disabled_reason)->toBeNull()
        ->and($user->disabled_by)->toBeNull();

    Notification::assertSentTo($user, AccountEnabled::class);

    $this->actingAs($user)->get(route('purchases.index'))->assertOk();
});
