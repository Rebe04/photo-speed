<?php

use App\Enums\Role;
use App\Models\PayoutAccount;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Notifications\PhotographerApplicationRejected;
use App\Notifications\PhotographerApplicationSubmitted;
use App\Notifications\PhotographerVerified;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Pedir el rol de fotógrafo desde la cuenta y postularse para la
 * verificación (docs/ESPECIFICACION.md §2.2, tarea 1.3b): el rol se da al
 * pedirlo, con los términos para fotógrafos, y la postulación (perfil,
 * documento y cuenta de pago) va a revisión del admin, que la verifica o la
 * rechaza con un motivo.
 */

beforeEach(fn () => Notification::fake());

function applicationAdmin(): User
{
    return User::factory()->create()->assignRole(Role::Athlete, Role::Admin);
}

/**
 * Un fotógrafo con perfil, documento y cuenta de pago, todavía sin enviar.
 */
function readyApplicant(): User
{
    $profile = PhotographerProfile::factory()->create();
    $profile->user->assignRole(Role::Athlete, Role::Photographer);
    PayoutAccount::factory()->for($profile->user)->create();

    return $profile->user;
}

test('an account asks for the photographer role accepting the terms for photographers', function () {
    $athlete = User::factory()->create()->assignRole(Role::Athlete);

    $this->actingAs($athlete)
        ->post(route('photographer-profile.become'), ['terms' => '1'])
        ->assertRedirect(route('photographer-profile.edit'));

    $athlete->refresh();

    expect($athlete->hasAllRoles([Role::Athlete, Role::Photographer]))->toBeTrue()
        ->and($athlete->photographer_terms_version)->toBe(config('photospeed.terms_version'))
        ->and($athlete->photographer_terms_accepted_at)->not->toBeNull()
        // Ya no es lo mismo que verificado: le falta la postulación.
        ->and($athlete->isVerifiedPhotographer())->toBeFalse();

    $this->actingAs($athlete)
        ->get(route('photographer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/photographer-profile')
            ->where('application', ['status' => 'draft', 'rejectionReason' => null, 'ready' => false]));
});

test('the role needs the terms for photographers', function () {
    $athlete = User::factory()->create()->assignRole(Role::Athlete);

    $this->actingAs($athlete)
        ->post(route('photographer-profile.become'), [])
        ->assertSessionHasErrors('terms');

    expect($athlete->fresh()->hasRole(Role::Photographer))->toBeFalse();
});

test('organizers and admins can ask for the role too, but a photographer cannot ask again', function () {
    $organizer = User::factory()->create()->assignRole(Role::Athlete, Role::Organizer);

    $this->actingAs($organizer)->post(route('photographer-profile.become'), ['terms' => '1'])->assertRedirect();

    expect($organizer->fresh()->hasAllRoles([Role::Organizer, Role::Photographer]))->toBeTrue();

    $this->actingAs($organizer->fresh())->post(route('photographer-profile.become'), ['terms' => '1'])->assertForbidden();
});

test('guests cannot ask for the role', function () {
    $this->post(route('photographer-profile.become'), ['terms' => '1'])->assertRedirect(route('login'));
});

test('a complete application goes to review and the admins get an email', function () {
    $admin = applicationAdmin();
    $user = readyApplicant();

    $this->actingAs($user)
        ->post(route('photographer-profile.submit'))
        ->assertRedirect(route('photographer-profile.edit'))
        ->assertSessionHasNoErrors();

    expect($user->photographerProfile->fresh()->isSubmitted())->toBeTrue();
    Notification::assertSentTo($admin, PhotographerApplicationSubmitted::class);

    $this->actingAs($user)
        ->get(route('photographer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('application.status', 'submitted'));

    $this->actingAs($admin)
        ->get(route('admin.verifications.index'))
        ->assertInertia(fn (Assert $page) => $page->where('photographers.0.id', $user->photographerProfile->id));

    // Enviarla otra vez mientras está en revisión no vuelve a avisar.
    $this->actingAs($user)->post(route('photographer-profile.submit'));

    Notification::assertSentToTimes($admin, PhotographerApplicationSubmitted::class, 1);
});

test('an incomplete application cannot be sent', function (Closure $setup) {
    applicationAdmin();
    $user = $setup();

    $this->actingAs($user)
        ->post(route('photographer-profile.submit'))
        ->assertSessionHasErrors('application');

    expect($user->photographerProfile?->fresh()?->isSubmitted() ?? false)->toBeFalse();
    Notification::assertNothingSent();
})->with([
    'without profile' => [fn () => User::factory()->withIdentity()->create()->assignRole(Role::Athlete, Role::Photographer)],
    'without payout account' => [function () {
        $profile = PhotographerProfile::factory()->create();

        return $profile->user->assignRole(Role::Athlete, Role::Photographer);
    }],
]);

test('only photographers send an application', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Athlete))
        ->post(route('photographer-profile.submit'))
        ->assertForbidden();
});

test('the admin rejects an application with a reason, and the photographer fixes it and sends it again', function () {
    $admin = applicationAdmin();
    $user = readyApplicant();
    $this->actingAs($user)->post(route('photographer-profile.submit'));
    $profile = $user->photographerProfile;

    $this->actingAs($admin)
        ->post(route('admin.photographers.reject', $profile), ['reason' => 'El documento no coincide con la cuenta de pago.'])
        ->assertRedirect(route('admin.verifications.index'));

    $profile->refresh();

    expect($profile->isRejected())->toBeTrue()
        ->and($profile->isSubmitted())->toBeFalse()
        ->and($profile->rejection_reason)->toBe('El documento no coincide con la cuenta de pago.');
    Notification::assertSentTo($user, PhotographerApplicationRejected::class);

    $this->actingAs($admin)
        ->get(route('admin.verifications.index'))
        ->assertInertia(fn (Assert $page) => $page->has('photographers', 0));

    $this->actingAs($user)
        ->get(route('photographer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('application.status', 'rejected')
            ->where('application.rejectionReason', 'El documento no coincide con la cuenta de pago.'));

    $this->actingAs($user)->post(route('photographer-profile.submit'))->assertSessionHasNoErrors();

    expect($profile->fresh()->isSubmitted())->toBeTrue()
        ->and($profile->fresh()->rejection_reason)->toBeNull();
    Notification::assertSentToTimes($admin, PhotographerApplicationSubmitted::class, 2);
});

test('a rejection needs a reason', function () {
    $user = readyApplicant();
    $this->actingAs($user)->post(route('photographer-profile.submit'));

    $this->actingAs(applicationAdmin())
        ->post(route('admin.photographers.reject', $user->photographerProfile), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($user->photographerProfile->fresh()->isSubmitted())->toBeTrue();
});

test('only applications in review are verified or rejected, and never by their owner or a non admin', function () {
    $draft = readyApplicant()->photographerProfile;
    $admin = applicationAdmin();

    $this->actingAs($admin)->post(route('admin.photographers.verify', $draft))->assertForbidden();
    $this->actingAs($admin)->post(route('admin.photographers.reject', $draft), ['reason' => 'No'])->assertForbidden();

    $user = readyApplicant();
    $this->actingAs($user)->post(route('photographer-profile.submit'));

    $this->actingAs($user)->post(route('admin.photographers.reject', $user->photographerProfile), ['reason' => 'No'])->assertForbidden();

    $user->assignRole(Role::Admin);
    $this->actingAs($user->fresh())->post(route('admin.photographers.verify', $user->photographerProfile))->assertForbidden();

    expect($draft->fresh()->isVerified())->toBeFalse()
        ->and($user->photographerProfile->fresh()->isVerified())->toBeFalse();
});

test('verifying an application ends it', function () {
    $user = readyApplicant();
    $this->actingAs($user)->post(route('photographer-profile.submit'));

    $this->actingAs(applicationAdmin())
        ->post(route('admin.photographers.verify', $user->photographerProfile))
        ->assertRedirect(route('admin.verifications.index'));

    Notification::assertSentTo($user, PhotographerVerified::class);

    $this->actingAs($user->fresh())
        ->get(route('photographer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('application.status', 'verified'));
});

test('the sales panel tells an unverified photographer how their application goes', function () {
    $user = readyApplicant();

    $notice = fn () => $this->actingAs($user->fresh())->get(route('dashboard'))->inertiaProps('application');

    expect($notice())->toBe(['status' => 'draft', 'rejectionReason' => null]);

    $this->actingAs($user)->post(route('photographer-profile.submit'));

    expect($notice())->toBe(['status' => 'submitted', 'rejectionReason' => null]);

    $this->actingAs(applicationAdmin())
        ->post(route('admin.photographers.reject', $user->photographerProfile), ['reason' => 'Falta el celular.']);

    expect($notice())->toBe(['status' => 'rejected', 'rejectionReason' => 'Falta el celular.']);
});

test('a photographer without a profile is asked to complete the application, and a verified one sees no notice', function () {
    $new = User::factory()->create()->assignRole(Role::Athlete, Role::Photographer);

    $this->actingAs($new)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('application', ['status' => 'draft', 'rejectionReason' => null]));

    $verified = PhotographerProfile::factory()->verified()->create()->user->assignRole(Role::Athlete, Role::Photographer);

    $this->actingAs($verified)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('application', null));
});
