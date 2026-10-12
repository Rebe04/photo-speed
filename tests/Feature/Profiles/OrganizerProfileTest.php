<?php

use App\Enums\OrganizerProfileStatus;
use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Notifications\OrganizerRequestSubmitted;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Notification::fake());

/**
 * @return array<string, string>
 */
function organizerForm(array $overrides = []): array
{
    return [
        'organization_name' => 'Club Corredores del Valle',
        'nit' => '900.123.456-8',
        'phone' => '3001234567',
        'document_type' => 'cc',
        'document_number' => '43123456',
        'terms' => '1',
        ...$overrides,
    ];
}

test('any user can open the organizer request', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Athlete))
        ->get(route('organizer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/organizer-profile')
            ->where('profile', null),
        );
});

test('guests cannot open the organizer request', function () {
    $this->get(route('organizer-profile.edit'))->assertRedirect(route('login'));
});

test('sending the request leaves it pending, without the role, and tells the admins', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $user = User::factory()->create()->assignRole(Role::Athlete);

    $this->actingAs($user)
        ->patch(route('organizer-profile.update'), organizerForm())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer-profile.edit'));

    $profile = $user->fresh()->organizerProfile;

    expect($profile->status)->toBe(OrganizerProfileStatus::Pending)
        ->and($profile->nit)->toBe('900123456-8')
        ->and($profile->verified_at)->toBeNull()
        ->and($user->fresh()->hasRole(Role::Organizer))->toBeFalse();

    Notification::assertSentTo($admin, OrganizerRequestSubmitted::class);
    Notification::assertNotSentTo($user, OrganizerRequestSubmitted::class);
});

test('correcting a pending request does not tell the admins again', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $profile = OrganizerProfile::factory()->create();

    $this->actingAs($profile->user)
        ->patch(route('organizer-profile.update'), organizerForm(['organization_name' => 'Otro nombre']))
        ->assertSessionHasNoErrors();

    expect($profile->fresh()->organization_name)->toBe('Otro nombre');
    Notification::assertNothingSentTo($admin);
});

test('a rejected request can be sent again', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $profile = OrganizerProfile::factory()->rejected()->create();

    $this->actingAs($profile->user)
        ->patch(route('organizer-profile.update'), organizerForm())
        ->assertSessionHasNoErrors();

    expect($profile->fresh())
        ->status->toBe(OrganizerProfileStatus::Pending)
        ->rejection_reason->toBeNull();

    Notification::assertSentTo($admin, OrganizerRequestSubmitted::class);
});

test('the user sees why the request was rejected', function () {
    $profile = OrganizerProfile::factory()->rejected('El NIT no corresponde a la organización.')->create();

    $this->actingAs($profile->user)
        ->get(route('organizer-profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profile.status', 'rejected')
            ->where('profile.rejectionReason', 'El NIT no corresponde a la organización.'),
        );
});

test('an approved organizer edits the name but not the nit or the document', function () {
    $profile = OrganizerProfile::factory()->approved()->create(['nit' => '900123456-8']);
    $user = $profile->user->assignRole(Role::Organizer);
    $document = $user->document_number;

    $this->actingAs($user)
        ->patch(route('organizer-profile.update'), organizerForm([
            'organization_name' => 'Nuevo nombre',
            'nit' => '800197268-4',
            'document_number' => '11111111',
        ]))
        ->assertSessionHasNoErrors();

    expect($profile->fresh())
        ->organization_name->toBe('Nuevo nombre')
        ->nit->toBe('900123456-8')
        ->status->toBe(OrganizerProfileStatus::Approved)
        ->and($user->fresh()->document_number)->toBe($document);

    Notification::assertNothingSent();
});

test('the nit is optional', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('organizer-profile.update'), organizerForm(['nit' => '']))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->organizerProfile->nit)->toBeNull();
});

test('the nit needs a valid check digit', function (string $nit, string $message) {
    $this->actingAs(User::factory()->create())
        ->patch(route('organizer-profile.update'), organizerForm(['nit' => $nit]))
        ->assertSessionHasErrors(['nit' => $message]);
})->with([
    'without check digit' => ['900123456', 'Escribe el NIT con su dígito de verificación, por ejemplo 900123456-7.'],
    'wrong check digit' => ['900123456-3', 'El dígito de verificación no corresponde a ese NIT. Revísalo en el RUT.'],
]);

test('the request accepts the terms for organizers and keeps their version', function () {
    $this->travelTo(now()->setDate(2026, 10, 20)->setTime(9, 30));
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('organizer-profile.update'), organizerForm())
        ->assertSessionHasNoErrors();

    expect($user->fresh()->organizerProfile)
        ->terms_version->toBe(config('photospeed.terms_version'))
        ->terms_accepted_at->toDateTimeString()->toBe('2026-10-20 09:30:00');
});

test('the request is not sent without accepting the terms for organizers', function (string $status) {
    $user = User::factory()->create();

    if ($status !== 'new') {
        OrganizerProfile::factory()->for($user)->create(['status' => $status]);
    }

    $this->actingAs($user)
        ->patch(route('organizer-profile.update'), organizerForm(['terms' => null]))
        ->assertSessionHasErrors(['terms' => 'Para enviar tu solicitud, acepta los términos para organizadores.']);

    expect($user->fresh()->organizerProfile?->status->value)->toBe($status === 'new' ? null : $status);
    Notification::assertNothingSent();
})->with(['new', 'pending', 'rejected']);

test('sending the request again accepts the current terms again', function (string $status) {
    $this->travelTo(now()->setDate(2026, 10, 20)->setTime(9, 30));
    $profile = OrganizerProfile::factory()->create([
        'status' => $status,
        'terms_version' => '2026-01-01',
        'terms_accepted_at' => '2026-01-01 08:00:00',
    ]);

    $this->actingAs($profile->user)
        ->patch(route('organizer-profile.update'), organizerForm())
        ->assertSessionHasNoErrors();

    expect($profile->fresh())
        ->terms_version->toBe(config('photospeed.terms_version'))
        ->terms_accepted_at->toDateTimeString()->toBe('2026-10-20 09:30:00');
})->with(['pending', 'rejected']);

test('an approved organizer saves the profile without accepting the terms again', function () {
    $profile = OrganizerProfile::factory()->approved()->create([
        'terms_version' => '2026-01-01',
        'terms_accepted_at' => '2026-01-01 08:00:00',
    ]);
    $user = $profile->user->assignRole(Role::Organizer);

    $this->actingAs($user)
        ->patch(route('organizer-profile.update'), organizerForm(['terms' => null]))
        ->assertSessionHasNoErrors();

    expect($profile->fresh()->terms_version)->toBe('2026-01-01');
});
