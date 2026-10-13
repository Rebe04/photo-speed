<?php

use App\Enums\EnrollmentMode;
use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\PayoutAccount;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Notifications\EnrollmentRequested;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function verifiedPhotographer(): User
{
    return PhotographerProfile::factory()->verified()->create()->user->assignRole([Role::Athlete, Role::Photographer]);
}

/**
 * Evento publicado el 15 de noviembre de 2026, con reglas.
 *
 * @param  array<string, mixed>  $rules
 */
function enrollableEvent(array $rules = []): Event
{
    return Event::factory()->published($rules)->create(['event_date' => '2026-11-15']);
}

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 10, 7)->setTime(10, 0));
});

test('in an open event a verified photographer is approved at once', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent();

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('photographer.events.show', $event));

    $enrollment = $event->enrollments()->sole();

    expect($enrollment->user_id)->toBe($photographer->id)
        ->and($enrollment->status)->toBe(EnrollmentStatus::Approved)
        ->and($enrollment->decided_at)->not->toBeNull()
        ->and($enrollment->guidelines_accepted_at)->toBeNull();

    Notification::assertNothingSent();
});

test('in an approval event the request waits and the organizer is told', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent(['enrollment_mode' => EnrollmentMode::Approval]);

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasNoErrors();

    expect($event->enrollments()->sole()->status)->toBe(EnrollmentStatus::Pending);

    Notification::assertSentTo($event->organizer, EnrollmentRequested::class);
});

test('only verified photographers can enroll', function () {
    $photographer = PhotographerProfile::factory()->create()->user->assignRole([Role::Athlete, Role::Photographer]);
    $event = enrollableEvent();

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors('enrollment');

    expect($event->enrollments()->exists())->toBeFalse();
});

test('users without the photographer role cannot enroll', function () {
    $event = enrollableEvent();

    $this->actingAs(User::factory()->create()->assignRole(Role::Athlete))
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertForbidden();
});

test('draft events do not exist for photographers', function () {
    $event = Event::factory()->withRules()->create(['event_date' => '2026-11-15']);

    $this->actingAs(verifiedPhotographer())
        ->get(route('photographer.events.show', $event))
        ->assertNotFound();

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertNotFound();
});

test('the guidelines must be accepted when the event has them', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent(['guidelines' => 'Usa el chaleco de prensa.']);

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors('accept_guidelines');

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event), ['accept_guidelines' => '1'])
        ->assertSessionHasNoErrors();

    expect($event->enrollments()->sole()->guidelines_accepted_at)->not->toBeNull();
});

test('by default enrollment closes the day before the event at midnight', function () {
    $event = enrollableEvent();

    expect($event->enrollmentClosesAt()->toDateTimeString())->toBe('2026-11-14 23:59:59');

    $this->travelTo(now()->setDate(2026, 11, 14)->setTime(23, 59, 58));
    expect($event->fresh()->isOpenForEnrollment())->toBeTrue();

    $this->travelTo(now()->setDate(2026, 11, 15)->setTime(0, 0, 0));
    expect($event->fresh()->isOpenForEnrollment())->toBeFalse();

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors(['enrollment' => __('Enrollment for this event is closed.')]);
});

test('the organizer can close enrollment earlier', function () {
    $event = enrollableEvent(['enrollment_deadline' => '2026-11-01 23:59:59']);

    $this->travelTo(now()->setDate(2026, 11, 2)->setTime(8, 0));

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors('enrollment');
});

test('closed events take no photographers', function () {
    $event = enrollableEvent();
    $event->forceFill(['status' => EventStatus::Closed])->save();

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors('enrollment');
});

test('only approved photographers take a spot', function () {
    $event = enrollableEvent(['max_photographers' => 2]);
    EventPhotographer::factory()->for($event)->create();
    EventPhotographer::factory()->for($event)->pending()->create();
    EventPhotographer::factory()->for($event)->rejected()->create();

    expect($event->photographerSpotsLeft())->toBe(1);

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasNoErrors();

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors(['enrollment' => __('This event has no photographer spots left.')]);

    expect($event->approvedPhotographersCount())->toBe(2);
});

test('an approval event takes requests even when full', function () {
    $event = enrollableEvent(['enrollment_mode' => EnrollmentMode::Approval, 'max_photographers' => 1]);
    EventPhotographer::factory()->for($event)->create();

    $this->actingAs(verifiedPhotographer())
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasNoErrors();

    expect($event->enrollments()->where('status', EnrollmentStatus::Pending)->count())->toBe(1);
});

test('a photographer enrolls only once', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent();
    EventPhotographer::factory()->for($event)->by($photographer)->pending()->create();

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors(['enrollment' => __('You are already enrolled in this event.')]);
});

test('a rejected photographer cannot ask again', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent();
    EventPhotographer::factory()->for($event)->by($photographer)->rejected()->create();

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasErrors(['enrollment' => __('The organizer did not approve your enrollment in this event.')]);

    $this->actingAs($photographer)
        ->delete(route('photographer.events.enrollment.destroy', $event))
        ->assertSessionHasErrors('enrollment');

    expect($event->enrollments()->sole()->status)->toBe(EnrollmentStatus::Rejected);
});

test('the organizer enrolling in their own event is approved without review', function () {
    $event = enrollableEvent(['enrollment_mode' => EnrollmentMode::Approval]);
    $organizer = $event->organizer;
    PhotographerProfile::factory()->verified()->for($organizer)->create();
    $organizer->assignRole(Role::Photographer);

    $this->actingAs($organizer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasNoErrors();

    expect($event->enrollments()->sole()->status)->toBe(EnrollmentStatus::Approved);
    Notification::assertNothingSent();
});

test('a photographer can leave while enrollment is open and enroll again', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent(['max_photographers' => 1]);
    EventPhotographer::factory()->for($event)->by($photographer)->create();

    $this->actingAs($photographer)
        ->delete(route('photographer.events.enrollment.destroy', $event))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('photographer.events.show', $event));

    expect($event->enrollments()->exists())->toBeFalse()
        ->and($event->photographerSpotsLeft())->toBe(1);

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $event))
        ->assertSessionHasNoErrors();
});

test('a photographer cannot leave after enrollment closes', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent();
    EventPhotographer::factory()->for($event)->by($photographer)->create();

    $this->travelTo(now()->setDate(2026, 11, 15));

    $this->actingAs($photographer)
        ->delete(route('photographer.events.enrollment.destroy', $event))
        ->assertSessionHasErrors('enrollment');

    expect($event->enrollments()->exists())->toBeTrue();
});

test('a photographer with uploaded photos cannot leave', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent();
    EventPhotographer::factory()->for($event)->by($photographer)->create(['photos_count' => 3]);

    $this->actingAs($photographer)
        ->delete(route('photographer.events.enrollment.destroy', $event))
        ->assertSessionHasErrors('enrollment');
});

test('the event page shows what the photographer needs to know', function () {
    $photographer = verifiedPhotographer();
    $event = enrollableEvent([
        'guidelines' => 'Usa el chaleco.',
        'max_photographers' => 5,
        'max_photos_per_photographer' => 800,
        'organizer_fee_bps' => 500,
    ]);
    EventPhotographer::factory()->for($event)->create();

    $this->actingAs($photographer)
        ->get(route('photographer.events.show', $event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/events/show')
            ->where('event.slug', $event->slug)
            ->where('rules.guidelines', 'Usa el chaleco.')
            ->where('rules.maxPhotosPerPhotographer', 800)
            ->where('rules.organizerFeeBps', 500)
            ->where('rules.platformFeeBps', 1500)
            ->where('enrollment.isOpen', true)
            ->where('enrollment.spotsLeft', 4)
            ->where('enrollment.status', null)
            ->where('enrollment.closesAt', '2026-11-14T23:59:59-05:00')
            ->where('verification.verified', true));
});

test('an unverified photographer sees what is missing', function () {
    $photographer = User::factory()->create()->assignRole([Role::Athlete, Role::Photographer]);
    PhotographerProfile::factory()->for($photographer)->create();

    $this->actingAs($photographer)
        ->get(route('photographer.events.show', enrollableEvent()))
        ->assertInertia(fn (Assert $page) => $page
            ->where('verification', [
                'verified' => false,
                'hasProfile' => true,
                'hasIdentity' => false,
                'hasPayoutAccount' => false,
                'ready' => false,
                'submitted' => false,
            ]));

    $photographer->update(['phone' => '3001234567', 'document_type' => 'cc', 'document_number' => '1020304050']);
    PayoutAccount::factory()->for($photographer)->create();

    $this->actingAs($photographer->fresh())
        ->get(route('photographer.events.show', enrollableEvent()))
        ->assertInertia(fn (Assert $page) => $page->where('verification.ready', true));
});

test('the events list splits my events from the open ones', function () {
    $photographer = verifiedPhotographer();
    $mine = enrollableEvent();
    EventPhotographer::factory()->for($mine)->by($photographer)->pending()->create();
    $open = enrollableEvent(['max_photographers' => 3]);
    $closed = enrollableEvent(['enrollment_deadline' => '2026-10-01 23:59:59']);
    $past = Event::factory()->published()->create(['event_date' => '2026-10-01']);
    $draft = Event::factory()->withRules()->create(['event_date' => '2026-11-20']);

    $this->actingAs($photographer)
        ->get(route('photographer.events.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/events/index')
            ->has('enrolled', 1)
            ->where('enrolled.0.slug', $mine->slug)
            ->where('enrolled.0.enrollmentStatus', 'pending')
            ->has('available', 1)
            ->where('available.0.slug', $open->slug)
            ->where('available.0.spotsLeft', 3)
            ->where('available.0.isOpen', true));
});
