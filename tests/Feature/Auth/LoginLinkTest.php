<?php

use App\Models\Event;
use App\Models\User;
use App\Notifications\LoginLinkNotice;
use App\Support\LoginLink;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Entrar sin contraseña (§4.3, tarea 1.16): las cuentas creadas en el
 * checkout no tienen contraseña y entran con un enlace al correo. Sirve una
 * vez, vence y verifica el correo.
 */

/**
 * Pide el enlace y devuelve el que llegó al correo.
 */
function requestLoginLink(User $user, ?string $email = null): string
{
    Notification::fake();

    test()->post(route('login-link.store'), ['email' => $email ?? $user->email])->assertSessionHasNoErrors();

    $url = null;
    Notification::assertSentTo($user, LoginLinkNotice::class, function (LoginLinkNotice $notice) use ($user, &$url): bool {
        $url = $notice->toMail($user)->actionUrl;

        return true;
    });

    return $url;
}

test('anyone can open the page to ask for a link', function () {
    $this->get(route('login-link.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/login-link'));

    // También con otra cuenta abierta: el enlace puede ser para otra.
    $this->actingAs(User::factory()->create())
        ->get(route('login-link.create'))
        ->assertOk();
});

test('asking for a link says the same whether or not the account exists', function () {
    Notification::fake();
    $user = User::factory()->withoutPassword()->create(['email' => 'juanita@example.com']);

    $this->from(route('login-link.create'))
        ->post(route('login-link.store'), ['email' => '  JUANITA@example.com '])
        ->assertRedirect(route('login-link.create'))
        ->assertSessionHas('status', 'Si hay una cuenta con ese correo, le enviamos un enlace para entrar.');

    $this->from(route('login-link.create'))
        ->post(route('login-link.store'), ['email' => 'nadie@example.com'])
        ->assertRedirect(route('login-link.create'))
        ->assertSessionHas('status', 'Si hay una cuenta con ese correo, le enviamos un enlace para entrar.');

    Notification::assertSentToTimes($user, LoginLinkNotice::class, 1);
    Notification::assertCount(1);
});

test('the same email can ask for a few links an hour', function () {
    Notification::fake();
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login-link.store'), ['email' => $user->email])->assertSessionHasNoErrors();
    }

    $this->post(route('login-link.store'), ['email' => $user->email])->assertSessionHasErrors('email');
    Notification::assertSentToTimes($user, LoginLinkNotice::class, 5);
});

test('the same address can ask for a hundred links an hour', function () {
    Notification::fake();

    // Un festival (1.22): muchos corredores detrás de la misma IP.
    foreach (range(1, 100) as $runner) {
        $this->post(route('login-link.store'), ['email' => "corredor{$runner}@example.com"])->assertSessionHasNoErrors();
    }

    $this->post(route('login-link.store'), ['email' => 'otro@example.com'])
        ->assertSessionHasErrors(['email' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.']);
});

test('opening the link only shows a button: it does not sign in or spend the link', function () {
    $user = User::factory()->withoutPassword()->unverified()->create();
    $url = requestLoginLink($user);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login-link-confirm')
            ->where('state', 'ready')
            ->where('email', $user->email)
            ->where('action', $url));

    $this->assertGuest();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'ready'));
});

test('the button signs in, verifies the email and goes to the purchases', function () {
    Events::fake([Verified::class]);
    $user = User::factory()->withoutPassword()->unverified()->create();
    $url = requestLoginLink($user);

    $this->post($url)->assertRedirect(route('purchases.index'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Events::assertDispatched(Verified::class);
});

test('a link works once', function () {
    $user = User::factory()->withoutPassword()->create();
    $url = requestLoginLink($user);

    $this->post($url)->assertRedirect(route('purchases.index'));
    auth()->logout();

    $this->post($url)->assertRedirect($url);
    $this->assertGuest();

    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('state', 'used')
        ->where('email', null));
});

test('a link expires', function () {
    $user = User::factory()->withoutPassword()->create();
    $url = requestLoginLink($user);

    $this->travel((int) config('photospeed.login_link_minutes') + 1)->minutes();

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
    $this->post($url)->assertRedirect($url);
    $this->assertGuest();
});

test('a link cannot be changed to sign in to another account', function () {
    $user = User::factory()->withoutPassword()->create();
    $other = User::factory()->withoutPassword()->create();
    $url = str_replace("/entrar-con-correo/{$user->id}?", "/entrar-con-correo/{$other->id}?", requestLoginLink($user));

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
    $this->post($url);
    $this->assertGuest();
});

test('a link stops working when the account changes its email', function () {
    $user = User::factory()->withoutPassword()->create();
    $url = requestLoginLink($user);

    $user->forceFill(['email' => 'nuevo@example.com'])->save();

    $this->post($url);
    $this->assertGuest();

    // El hash del correo nuevo en el cuerpo no cuenta: no está firmado.
    $this->post($url, ['hash' => sha1('nuevo@example.com')]);
    $this->assertGuest();
});

test('a used link cannot be reused with another nonce in the body', function () {
    $user = User::factory()->withoutPassword()->create();
    $url = requestLoginLink($user);

    $this->post($url)->assertRedirect(route('purchases.index'));
    auth()->logout();

    $this->post($url, ['nonce' => 'otro-nonce', 'expires' => now()->addYear()->getTimestamp(), 'evento' => 'otro'])
        ->assertRedirect($url);
    $this->assertGuest();
});

test('a used link stays used when the cache is cleared', function () {
    $user = User::factory()->withoutPassword()->create();
    $url = requestLoginLink($user);

    $this->post($url);
    auth()->logout();
    Cache::flush();

    $this->post($url);
    $this->assertGuest();
});

test('a link to an account that does not exist looks like any broken link', function (string $id) {
    $user = User::factory()->withoutPassword()->create();
    $url = str_replace("/entrar-con-correo/{$user->id}?", "/entrar-con-correo/{$id}?", requestLoginLink($user));

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
})->with(['missing id' => '999999', 'not a number' => 'abc']);

test('the event of a purchase link cannot be changed', function () {
    $user = User::factory()->withoutPassword()->create();
    $event = Event::factory()->published()->create();
    $url = str_replace("evento={$event->slug}", 'evento=otro-evento', LoginLink::purchase($user, $event));

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
});

test('the purchase link expires after its days', function () {
    $user = User::factory()->withoutPassword()->create();
    $url = LoginLink::purchase($user, Event::factory()->published()->create());

    $this->travel((int) config('photospeed.purchase_link_days'))->days();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'ready'));

    $this->travel(1)->minutes();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
});

test('an account with two factor authentication still asks for the code', function () {
    $user = User::factory()->withTwoFactor()->create();
    $url = requestLoginLink($user);

    $this->post($url)->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    expect(session('login.id'))->toBe($user->id);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect(route('purchases.index'));
    $this->assertAuthenticatedAs($user);
});

test('the purchase link goes to the photos of the event', function () {
    $user = User::factory()->withoutPassword()->create();
    $event = Event::factory()->published()->create();

    $this->post(LoginLink::purchase($user, $event))->assertRedirect(route('purchases.show', $event->slug));
    $this->assertAuthenticatedAs($user);
});

test('opening a link already signed in to that account goes straight to the purchases', function () {
    $user = User::factory()->create();
    $url = LoginLink::requested($user);

    $this->actingAs($user)->get($url)->assertRedirect(route('purchases.index'));

    // No lo gastó.
    auth()->logout();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'ready'));
});

test('a link signs in to its account even with another one signed in', function () {
    $user = User::factory()->withoutPassword()->create();
    $other = User::factory()->create();

    $this->actingAs($other)->post(LoginLink::requested($user))->assertRedirect(route('purchases.index'));

    $this->assertAuthenticatedAs($user);
});
