<?php

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\PhotographerProfile;
use App\Models\Sport;
use App\Models\User;
use App\Notifications\EnrollmentApproved;
use App\Notifications\EnrollmentRejected;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Eventos de hoy e invitaciones a fotógrafos: solo el superadmin
 * (docs/ESPECIFICACION.md §4.1 y §4.2).
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 11, 13)->setTime(9, 0));
    config(['photospeed.super_admins' => ['boss@example.com']]);

    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole([Role::Admin, Role::Organizer]);
});

function sameDayForm(string $date): array
{
    return [
        'name' => 'Festival de la Ciudad',
        'sport_id' => Sport::query()->where('slug', 'running')->value('id'),
        'event_date' => $date,
        'start_time' => '15:00',
        'city' => 'Villavicencio, Meta',
        'venue' => 'Parque Los Fundadores',
        'has_minors' => '0',
    ];
}

function invitee(string $email = 'foto@example.com'): User
{
    $user = User::factory()->create(['email' => $email])->assignRole([Role::Athlete, Role::Photographer]);
    PhotographerProfile::factory()->for($user)->verified()->create();

    return $user;
}

test('only the super admin creates an event for today', function () {
    $organizer = User::factory()->create()->assignRole(Role::Organizer);

    $this->actingAs($organizer)
        ->post(route('organizer.events.store'), sameDayForm('2026-11-13'))
        ->assertSessionHasErrors(['event_date' => __('The event date must be from tomorrow on.')]);

    $this->actingAs($this->super)
        ->post(route('organizer.events.store'), sameDayForm('2026-11-12'))
        ->assertSessionHasErrors(['event_date' => __('The event date must be from today on.')]);

    $this->actingAs($this->super)
        ->post(route('organizer.events.store'), sameDayForm('2026-11-13'))
        ->assertSessionHasNoErrors();

    expect(Event::query()->where('organizer_id', $this->super->id)->sole()->event_date->toDateString())->toBe('2026-11-13');
});

test('the super admin invites a photographer after enrollment closed', function () {
    $event = Event::factory()->for($this->super, 'organizer')->published()->create(['event_date' => '2026-11-13']);
    $photographer = invitee();

    expect($event->fresh()->isOpenForEnrollment())->toBeFalse();

    $this->actingAs($this->super)
        ->get(route('organizer.events.photographers.index', $event))
        ->assertInertia(fn (Assert $page) => $page->where('canInvite', true));

    $this->actingAs($this->super)
        ->post(route('organizer.events.photographers.invite', $event), ['email' => ' FOTO@example.com '])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.photographers.index', $event));

    $enrollment = EventPhotographer::query()->sole();

    expect($enrollment->user_id)->toBe($photographer->id)
        ->and($enrollment->status)->toBe(EnrollmentStatus::Approved);

    Notification::assertSentTo($photographer, EnrollmentApproved::class);

    // Las inscripciones siguen cerradas: el invitado no se retira.
    $this->actingAs($photographer)
        ->delete(route('photographer.events.enrollment.destroy', $event))
        ->assertSessionHasErrors('enrollment');

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Approved);
});

test('an invitation approves a pending or rejected request, once', function () {
    $event = Event::factory()->for($this->super, 'organizer')->published()->create(['event_date' => '2026-11-13']);
    $photographer = invitee();
    EventPhotographer::factory()->for($event)->for($photographer, 'photographer')->create(['status' => EnrollmentStatus::Rejected, 'rejection_reason' => 'Sin cupo']);

    $this->actingAs($this->super)->post(route('organizer.events.photographers.invite', $event), ['email' => 'foto@example.com'])->assertSessionHasNoErrors();

    expect(EventPhotographer::query()->sole())
        ->status->toBe(EnrollmentStatus::Approved)
        ->rejection_reason->toBeNull();

    $this->actingAs($this->super)
        ->post(route('organizer.events.photographers.invite', $event), ['email' => 'foto@example.com'])
        ->assertSessionHasErrors(['email' => __('That photographer is already in the event.')]);
});

test('only verified photographers are invited, to a published event with spots left', function () {
    $draft = Event::factory()->for($this->super, 'organizer')->withRules()->create(['event_date' => '2026-11-13']);
    $full = Event::factory()->for($this->super, 'organizer')->published(['max_photographers' => 1])->create(['event_date' => '2026-11-13']);
    invitee();
    $this->actingAs($this->super)->post(route('organizer.events.photographers.invite', $full), ['email' => 'foto@example.com']);
    invitee('otro@example.com');
    $unverified = User::factory()->create(['email' => 'nuevo@example.com'])->assignRole(Role::Photographer);
    PhotographerProfile::factory()->for($unverified)->submitted()->create();

    $error = fn (Event $event, string $email) => $this->actingAs($this->super)
        ->post(route('organizer.events.photographers.invite', $event), ['email' => $email]);

    $error($draft, 'otro@example.com')->assertSessionHasErrors(['email' => __('Publish the event before inviting photographers.')]);
    $error($full, 'nuevo@example.com')->assertSessionHasErrors(['email' => __('There is no verified photographer with that email.')]);
    $error($full, 'nadie@example.com')->assertSessionHasErrors(['email' => __('There is no verified photographer with that email.')]);
    $error($full, 'otro@example.com')->assertSessionHasErrors(['email' => __('This event has no photographer spots left.')]);

    expect(EventPhotographer::query()->count())->toBe(1);
});

test('the super admin removes an approved photographer after enrollment closed, with a reason on record', function () {
    Log::spy();
    $event = Event::factory()->for($this->super, 'organizer')->published()->create(['event_date' => '2026-11-13']);
    $photographer = invitee();
    $this->actingAs($this->super)->post(route('organizer.events.photographers.invite', $event), ['email' => 'foto@example.com']);
    $enrollment = EventPhotographer::query()->sole();
    $enrollment->forceFill(['photos_count' => 12])->save();

    $this->actingAs($this->super)
        ->post(route('organizer.events.photographers.reject', [$event, $enrollment]), ['reason' => ' '])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->super)
        ->post(route('organizer.events.photographers.reject', [$event, $enrollment]), ['reason' => 'No llegó al evento.'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.photographers.index', $event));

    expect($enrollment->fresh())
        ->status->toBe(EnrollmentStatus::Rejected)
        ->rejection_reason->toBe('No llegó al evento.')
        ->and($photographer->can('uploadPhotos', $event->fresh()))->toBeFalse();

    Notification::assertSentTo($photographer, EnrollmentRejected::class, fn (EnrollmentRejected $notification) => $notification->removed);
    Log::shouldHaveReceived('notice')->with('Super admin removed a photographer after enrollment closed.', [
        'admin_id' => $this->super->id,
        'event_id' => $event->id,
        'user_id' => $photographer->id,
        'photos_count' => 12,
        'reason' => 'No llegó al evento.',
    ]);
});

test('after enrollment closed a plain organizer still cannot remove anyone', function () {
    $organizer = User::factory()->create()->assignRole(Role::Organizer);
    $event = Event::factory()->for($organizer, 'organizer')->published()->create(['event_date' => '2026-11-13']);
    $enrollment = EventPhotographer::factory()->for($event)->for(invitee(), 'photographer')->create(['status' => EnrollmentStatus::Approved]);

    $this->actingAs($organizer)
        ->post(route('organizer.events.photographers.reject', [$event, $enrollment]), ['reason' => 'Prueba'])
        ->assertSessionHasErrors(['enrollment' => __('Enrollment for this event is closed.')]);

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Approved);
});

test('a plain organizer cannot invite photographers', function () {
    $organizer = User::factory()->create()->assignRole(Role::Organizer);
    $event = Event::factory()->for($organizer, 'organizer')->published()->create(['event_date' => '2026-11-20']);
    invitee();

    $this->actingAs($organizer)
        ->get(route('organizer.events.photographers.index', $event))
        ->assertInertia(fn (Assert $page) => $page->where('canInvite', false));

    $this->actingAs($organizer)
        ->post(route('organizer.events.photographers.invite', $event), ['email' => 'foto@example.com'])
        ->assertForbidden();

    // Ni el superadmin en un evento ajeno.
    $this->actingAs($this->super)
        ->post(route('organizer.events.photographers.invite', $event), ['email' => 'foto@example.com'])
        ->assertForbidden();

    expect(EventPhotographer::query()->count())->toBe(0);
});
