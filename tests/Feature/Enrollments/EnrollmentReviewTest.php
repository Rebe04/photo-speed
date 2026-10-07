<?php

use App\Enums\EnrollmentMode;
use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Notifications\EnrollmentApproved;
use App\Notifications\EnrollmentRejected;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 10, 7)->setTime(10, 0));

    $this->event = Event::factory()->published(['enrollment_mode' => EnrollmentMode::Approval])
        ->create(['event_date' => '2026-11-15']);
    $this->organizer = $this->event->organizer;
});

test('the organizer sees the requests first, then the approved and the rejected', function () {
    $approved = EventPhotographer::factory()->for($this->event)->create();
    $rejected = EventPhotographer::factory()->for($this->event)->rejected('Sin chaleco')->create();
    $pending = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.photographers.index', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/photographers')
            ->where('photographers.0.id', $pending->id)
            ->where('photographers.1.id', $approved->id)
            ->where('photographers.2.id', $rejected->id)
            ->where('photographers.2.rejectionReason', 'Sin chaleco')
            ->where('photographers.0.verified', true)
            ->where('photographers.0.canReview', true)
            ->where('enrollment.approved', 1)
            ->where('enrollment.isOpen', true)
            ->where('enrollment.mode', 'approval'));
});

test('other organizers cannot see or review the photographers', function () {
    $other = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $enrollment = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($other)
        ->get(route('organizer.events.photographers.index', $this->event))
        ->assertForbidden();

    $this->actingAs($other)
        ->post(route('organizer.events.photographers.approve', [$this->event, $enrollment]))
        ->assertForbidden();

    $this->actingAs($other)
        ->post(route('organizer.events.photographers.reject', [$this->event, $enrollment]))
        ->assertForbidden();
});

test('an enrollment from another event is not found', function () {
    $enrollment = EventPhotographer::factory()->pending()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.approve', [$this->event, $enrollment]))
        ->assertNotFound();
});

test('approving a request tells the photographer', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.approve', [$this->event, $enrollment]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.photographers.index', $this->event));

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Approved);

    Notification::assertSentTo($enrollment->photographer, EnrollmentApproved::class);
});

test('approving needs a free spot', function () {
    $this->event->rules->update(['max_photographers' => 1]);
    EventPhotographer::factory()->for($this->event)->create();
    $enrollment = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.approve', [$this->event, $enrollment]))
        ->assertSessionHasErrors(['enrollment' => __('This event has no photographer spots left.')]);

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Pending);
});

test('rejecting a request keeps the optional reason and tells the photographer', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.reject', [$this->event, $enrollment]), ['reason' => '  Ya tenemos fotógrafos en esa zona. '])
        ->assertSessionHasNoErrors();

    $enrollment->refresh();

    expect($enrollment->status)->toBe(EnrollmentStatus::Rejected)
        ->and($enrollment->rejection_reason)->toBe('Ya tenemos fotógrafos en esa zona.');

    Notification::assertSentTo($enrollment->photographer, EnrollmentRejected::class, fn (EnrollmentRejected $notification) => ! $notification->removed);
});

test('the reason is optional', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.reject', [$this->event, $enrollment]), ['reason' => ''])
        ->assertSessionHasNoErrors();

    expect($enrollment->fresh()->rejection_reason)->toBeNull();
});

test('removing an approved photographer frees the spot', function () {
    $this->event->rules->update(['max_photographers' => 1]);
    $enrollment = EventPhotographer::factory()->for($this->event)->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.reject', [$this->event, $enrollment]))
        ->assertSessionHasNoErrors();

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Rejected)
        ->and($this->event->photographerSpotsLeft())->toBe(1);

    Notification::assertSentTo($enrollment->photographer, EnrollmentRejected::class, fn (EnrollmentRejected $notification) => $notification->removed);
});

test('a rejected photographer can be approved later', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->rejected('Falta chaleco')->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.approve', [$this->event, $enrollment]))
        ->assertSessionHasNoErrors();

    $enrollment->refresh();

    expect($enrollment->status)->toBe(EnrollmentStatus::Approved)
        ->and($enrollment->rejection_reason)->toBeNull();
});

test('nothing changes after enrollment closes', function () {
    $pending = EventPhotographer::factory()->for($this->event)->pending()->create();
    $approved = EventPhotographer::factory()->for($this->event)->create();

    $this->travelTo(now()->setDate(2026, 11, 15)->setTime(6, 0));

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.approve', [$this->event, $pending]))
        ->assertSessionHasErrors('enrollment');

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.reject', [$this->event, $approved]))
        ->assertSessionHasErrors('enrollment');

    expect($pending->fresh()->status)->toBe(EnrollmentStatus::Pending)
        ->and($approved->fresh()->status)->toBe(EnrollmentStatus::Approved);

    Notification::assertNothingSent();
});

test('the organizer does not review their own enrollment', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->by($this->organizer)->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.reject', [$this->event, $enrollment]))
        ->assertForbidden();
});

test('the reason has a limit', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->pending()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.photographers.reject', [$this->event, $enrollment]), ['reason' => str_repeat('a', 501)])
        ->assertSessionHasErrors('reason');
});
