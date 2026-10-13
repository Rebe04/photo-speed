<?php

use App\Enums\OrganizerProfileStatus;
use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\PayoutAccount;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Notifications\OrganizerRequestApproved;
use App\Notifications\OrganizerRequestRejected;
use App\Notifications\PhotographerVerified;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Notification::fake());

function admin(): User
{
    return User::factory()->create()->assignRole(Role::Athlete, Role::Admin);
}

/**
 * Fotógrafo con documento y cuenta de pago que envió su postulación, listo
 * para verificar.
 */
function readyPhotographer(): PhotographerProfile
{
    $profile = PhotographerProfile::factory()->submitted()->create();
    $profile->user->assignRole(Role::Photographer);
    PayoutAccount::factory()->for($profile->user)->create();

    return $profile;
}

test('only admins see the verification queue', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Organizer))
        ->get(route('admin.verifications.index'))
        ->assertForbidden();
});

test('guests are sent to log in', function () {
    $this->get(route('admin.verifications.index'))->assertRedirect(route('login'));
});

test('the queue lists pending requests and the photographer applications sent for review', function () {
    $pending = OrganizerProfile::factory()->create();
    OrganizerProfile::factory()->approved()->create();
    OrganizerProfile::factory()->rejected()->create();
    $unverified = readyPhotographer();
    PhotographerProfile::factory()->verified()->create();
    // Sin enviar su postulación todavía no está en la cola (1.3b).
    PhotographerProfile::factory()->create();

    $this->actingAs(admin())
        ->get(route('admin.verifications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/verifications')
            ->has('organizers', 1)
            ->where('organizers.0.id', $pending->id)
            ->where('organizers.0.user.document', 'CC '.$pending->user->document_number)
            ->has('photographers', 1)
            ->where('photographers.0.id', $unverified->id)
            ->where('photographers.0.ready', true)
            ->where('photographers.0.payoutAccount.method', 'nequi'),
        );
});

test('an admin does not see their own requests', function () {
    $admin = admin();
    OrganizerProfile::factory()->for($admin)->create();
    PhotographerProfile::factory()->for($admin)->create();

    $this->actingAs($admin)
        ->get(route('admin.verifications.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('organizers', 0)
            ->has('photographers', 0),
        );
});

test('approving a request gives the organizer role and emails the user', function () {
    $profile = OrganizerProfile::factory()->create();

    $this->actingAs(admin())
        ->post(route('admin.organizers.approve', $profile))
        ->assertRedirect(route('admin.verifications.index'));

    $profile->refresh();

    expect($profile->status)->toBe(OrganizerProfileStatus::Approved)
        ->and($profile->verified_at)->not->toBeNull()
        ->and($profile->user->hasRole(Role::Organizer))->toBeTrue()
        ->and($profile->user->identityIsLocked())->toBeTrue();

    Notification::assertSentTo($profile->user, OrganizerRequestApproved::class);
});

test('rejecting a request needs a reason that reaches the user', function () {
    $profile = OrganizerProfile::factory()->create();

    $this->actingAs(admin())
        ->post(route('admin.organizers.reject', $profile), ['reason' => ''])
        ->assertSessionHasErrors(['reason' => 'El campo motivo es obligatorio.']);

    $this->actingAs(admin())
        ->post(route('admin.organizers.reject', $profile), ['reason' => 'No encontramos el NIT en el RUES.'])
        ->assertRedirect(route('admin.verifications.index'));

    $profile->refresh();

    expect($profile->status)->toBe(OrganizerProfileStatus::Rejected)
        ->and($profile->rejection_reason)->toBe('No encontramos el NIT en el RUES.')
        ->and($profile->user->hasRole(Role::Organizer))->toBeFalse();

    Notification::assertSentTo($profile->user, OrganizerRequestRejected::class, function (OrganizerRequestRejected $notification) use ($profile) {
        return in_array('Motivo: No encontramos el NIT en el RUES.', $notification->toMail($profile->user)->introLines, true);
    });
});

test('a request that is no longer pending cannot be reviewed', function (string $route) {
    $profile = OrganizerProfile::factory()->approved()->create();

    $this->actingAs(admin())
        ->post(route($route, $profile), ['reason' => 'Motivo'])
        ->assertForbidden();
})->with(['admin.organizers.approve', 'admin.organizers.reject']);

test('nobody reviews their own request, not even an admin', function () {
    $admin = admin();
    $profile = OrganizerProfile::factory()->for($admin)->create();

    $this->actingAs($admin)->post(route('admin.organizers.approve', $profile))->assertForbidden();

    expect($admin->fresh()->hasRole(Role::Organizer))->toBeFalse();
});

test('non admins cannot approve or verify', function () {
    $organizer = OrganizerProfile::factory()->create();
    $photographer = readyPhotographer();
    $user = User::factory()->create()->assignRole(Role::Photographer, Role::Organizer);

    $this->actingAs($user)->post(route('admin.organizers.approve', $organizer))->assertForbidden();
    $this->actingAs($user)->post(route('admin.photographers.verify', $photographer))->assertForbidden();

    expect($organizer->fresh()->isPending())->toBeTrue()
        ->and($photographer->fresh()->isVerified())->toBeFalse();
});

test('verifying a photographer locks their document and emails them', function () {
    $profile = readyPhotographer();

    $this->actingAs(admin())
        ->post(route('admin.photographers.verify', $profile))
        ->assertRedirect(route('admin.verifications.index'));

    expect($profile->fresh()->isVerified())->toBeTrue()
        ->and($profile->user->fresh()->identityIsLocked())->toBeTrue();

    Notification::assertSentTo($profile->user, PhotographerVerified::class);
});

test('a photographer without a payout account cannot be verified yet', function () {
    $profile = PhotographerProfile::factory()->submitted()->create();

    $this->actingAs(admin())
        ->post(route('admin.photographers.verify', $profile))
        ->assertSessionHasErrors('photographer');

    expect($profile->fresh()->isVerified())->toBeFalse();
    Notification::assertNothingSent();
});
