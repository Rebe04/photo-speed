<?php

use App\Enums\EventStatus;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use App\Support\EventPhoto;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Fotógrafo aprobado en un evento publicado del 15 de noviembre de 2026 a
 * las 6:00 a. m., con subida hasta el 18 de noviembre (EventRuleFactory).
 *
 * @param  array<string, mixed>  $rules
 */
function uploaderEnrollment(array $rules = []): EventPhotographer
{
    $event = Event::factory()->published($rules)->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00']);

    return EventPhotographer::factory()->for($event)->create();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));
});

test('an approved photographer opens the uploader with the event, the window and the limits', function () {
    $enrollment = uploaderEnrollment(['max_photos_per_photographer' => 300]);
    $enrollment->forceFill(['photos_count' => 12])->save();

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/events/upload')
            ->where('event.slug', $enrollment->event->slug)
            ->where('event.name', $enrollment->event->name)
            ->where('event.eventDate', '2026-11-15')
            ->where('window.isOpen', true)
            ->where('window.closedReason', null)
            ->where('window.closesAt', '2026-11-18T23:59:59-05:00')
            ->where('quota.used', 12)
            ->where('quota.max', 300)
            ->where('limits.maxBytes', EventPhoto::MAX_BYTES)
            ->where('limits.batchSize', EventPhoto::BATCH_SIZE)
            ->where('limits.mimeTypes', ['image/jpeg'])
            ->where('uploaded', []));
});

test('without a photo limit the quota has no maximum', function () {
    $enrollment = uploaderEnrollment(['max_photos_per_photographer' => null]);

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertInertia(fn (Assert $page) => $page->where('quota.max', null));
});

test('the uploader lists the name and size of the photos already uploaded by the photographer to this event', function () {
    $enrollment = uploaderEnrollment();
    Photo::factory()->uploadedBy($enrollment)->create(['original_name' => 'IMG_0001.JPG', 'size_bytes' => 11_000_000]);
    Photo::factory()->uploadedBy($enrollment)->create(['original_name' => 'IMG_0002.JPG', 'size_bytes' => 12_500_000]);

    // De otro fotógrafo del mismo evento y del mismo fotógrafo en otro evento.
    Photo::factory()->uploadedBy(EventPhotographer::factory()->for($enrollment->event)->create())->create(['original_name' => 'DSC_1.JPG']);
    Photo::factory()->uploadedBy(EventPhotographer::factory()->by($enrollment->photographer)->create())->create(['original_name' => 'DSC_2.JPG']);

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertInertia(fn (Assert $page) => $page->where('uploaded', [
            ['name' => 'IMG_0001.JPG', 'size' => 11_000_000],
            ['name' => 'IMG_0002.JPG', 'size' => 12_500_000],
        ]));
});

test('the uploader opens with the window closed and says why', function (string $now, string $reason) {
    $enrollment = uploaderEnrollment();
    $this->travelTo(CarbonImmutable::parse($now));

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('window.isOpen', false)
            ->where('window.closedReason', $reason));
})->with([
    'before the start' => ['2026-11-15 05:59', 'La subida abre el 15 de noviembre, 6:00 a. m., a la hora de inicio del evento.'],
    'after the deadline' => ['2026-11-19 00:00', 'Ya pasó la fecha límite de subida de este evento.'],
]);

test('closed events show the uploader closed', function () {
    $enrollment = uploaderEnrollment();
    $enrollment->event->forceFill(['status' => EventStatus::Closed])->save();

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('window.isOpen', false)
            ->where('window.closedReason', 'Ya pasó la fecha límite de subida de este evento.'));
});

test('only photographers approved in the event open the uploader', function (Closure $makeUser) {
    $enrollment = uploaderEnrollment();

    $this->actingAs($makeUser($enrollment->event))
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertForbidden();
})->with([
    'pending' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->pending()->create()->photographer],
    'rejected' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->rejected()->create()->photographer],
    'not enrolled' => [fn (): User => EventPhotographer::factory()->create()->photographer],
    'approved but no longer a photographer' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->create()->photographer->removeRole(Role::Photographer)],
]);

test('guests are sent to log in', function () {
    $enrollment = uploaderEnrollment();

    $this->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertRedirect(route('login'));
});

test('draft events have no uploader', function () {
    $enrollment = uploaderEnrollment();
    $enrollment->event->forceFill(['status' => EventStatus::Draft])->save();

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertNotFound();
});

test('the organizer enrolled in their own event opens the uploader', function () {
    $enrollment = uploaderEnrollment();
    $organizer = $enrollment->event->organizer->assignRole(Role::Photographer);
    EventPhotographer::factory()->for($enrollment->event)->by($organizer)->create();

    $this->actingAs($organizer)
        ->get(route('photographer.events.photos.create', $enrollment->event))
        ->assertOk();
});
