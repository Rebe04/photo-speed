<?php

use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Jobs\ProcessPhotoJob;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use App\Support\EventPhoto;
use App\Support\Media;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El superadmin sube fotos a nombre de un fotógrafo aprobado del evento
 * (§4.2, tarea 1.38). El evento es del 15 de noviembre de 2026, con subida
 * hasta el 18 (EventRuleFactory); hoy es el 20: la subida ya cerró.
 */

beforeEach(function () {
    Storage::fake(Media::diskName());
    Queue::fake();
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00'));
});

/**
 * @param  array<string, mixed>  $rules
 */
function manualEnrollment(array $rules = []): EventPhotographer
{
    $event = Event::factory()->published($rules)->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00', 'status' => EventStatus::Selling]);

    return EventPhotographer::factory()->for($event)->create();
}

function manualOriginal(EventPhotographer $enrollment): string
{
    $path = EventPhoto::originalPath($enrollment->event_id, $enrollment->user_id, (string) Str::uuid());
    Media::disk()->put($path, str_repeat('x', 1024));
    // Subido ahora, con la hora del test.
    touch(Storage::disk(Media::diskName())->path($path), now()->getTimestamp());

    return $path;
}

/**
 * @return list<array{name: string, content_type: string, size: int}>
 */
function manualFiles(int $count): array
{
    return array_map(
        fn (int $i): array => ['name' => "DSC_{$i}.jpg", 'content_type' => 'image/jpeg', 'size' => 4_000_000],
        range(1, $count),
    );
}

/**
 * @return array{event: int, photographer: int}
 */
function manualRoute(EventPhotographer $enrollment): array
{
    return ['event' => $enrollment->event_id, 'photographer' => $enrollment->user_id];
}

test('the super admin uploads photos for a photographer after the upload deadline', function () {
    $enrollment = manualEnrollment();

    // El fotógrafo ya no puede.
    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => manualFiles(1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('files');

    $response = $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.upload-urls', manualRoute($enrollment)), ['files' => manualFiles(4)])
        ->assertOk()
        ->assertJsonCount(4, 'uploads');

    foreach ($response->json('uploads') as $upload) {
        expect(EventPhoto::isOriginalPathFor($enrollment->event_id, $enrollment->user_id, $upload['path']))->toBeTrue();
    }

    $path = manualOriginal($enrollment);

    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.store', manualRoute($enrollment)), ['path' => $path, 'name' => 'DSC_1.jpg'])
        ->assertCreated()
        ->assertJsonPath('photo.status', PhotoStatus::Uploaded->value);

    $photo = Photo::query()->sole();

    expect($photo->photographer_id)->toBe($enrollment->user_id)
        ->and($photo->uploaded_by)->toBe($this->super->id)
        ->and($photo->event_id)->toBe($enrollment->event_id)
        ->and($enrollment->fresh()->photos_count)->toBe(1);

    Queue::assertPushed(ProcessPhotoJob::class, fn (ProcessPhotoJob $job): bool => $job->photo->is($photo));
});

test('a photo the photographer uploads has no uploader', function () {
    $enrollment = manualEnrollment();
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));
    $path = manualOriginal($enrollment);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $path, 'name' => 'DSC_1.jpg'])
        ->assertCreated();

    expect(Photo::query()->sole()->uploaded_by)->toBeNull();
});

test('only the super admin uploads for a photographer', function (Closure $makeUser) {
    $enrollment = manualEnrollment();
    $user = $makeUser($enrollment);

    $this->actingAs($user)->get(route('admin.events.photos.create', $enrollment->event))->assertForbidden();
    $this->actingAs($user)
        ->postJson(route('admin.events.photos.upload-urls', manualRoute($enrollment)), ['files' => manualFiles(1)])
        ->assertForbidden();
    $this->actingAs($user)
        ->postJson(route('admin.events.photos.store', manualRoute($enrollment)), ['path' => manualOriginal($enrollment), 'name' => 'DSC_1.jpg'])
        ->assertForbidden();

    expect(Photo::query()->count())->toBe(0);
})->with([
    'another admin' => [fn (): User => User::factory()->create()->assignRole(Role::Admin)],
    'the photographer' => [fn (EventPhotographer $enrollment): User => $enrollment->photographer],
    'the organizer' => [fn (EventPhotographer $enrollment): User => $enrollment->event->organizer],
]);

test('photos only go to photographers approved in the event', function (Closure $makePhotographer) {
    $enrollment = manualEnrollment();
    $other = $makePhotographer($enrollment->event);

    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.upload-urls', ['event' => $enrollment->event_id, 'photographer' => $other->id]), ['files' => manualFiles(1)])
        ->assertForbidden()
        ->assertJsonPath('message', 'El fotógrafo no está aprobado en este evento.');
})->with([
    'pending' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->pending()->create()->photographer],
    'rejected' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->rejected()->create()->photographer],
    'approved in another event' => [fn (): User => EventPhotographer::factory()->create()->photographer],
    'no longer a photographer' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->create()->photographer->removeRole(Role::Photographer)],
]);

test('a closed event does not take photos, and a draft does not exist', function () {
    $enrollment = manualEnrollment();

    $enrollment->event->forceFill(['status' => EventStatus::Closed])->save();
    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.upload-urls', manualRoute($enrollment)), ['files' => manualFiles(1)])
        ->assertForbidden()
        ->assertJsonPath('message', 'Este evento ya cerró y no recibe fotos.');

    $enrollment->event->forceFill(['status' => EventStatus::Draft])->save();
    $this->actingAs($this->super)->get(route('admin.events.photos.create', $enrollment->event))->assertNotFound();
});

test('the quota of the photographer still counts', function () {
    $enrollment = manualEnrollment(['max_photos_per_photographer' => 1]);
    $enrollment->forceFill(['photos_count' => 1])->save();

    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.upload-urls', manualRoute($enrollment)), ['files' => manualFiles(1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('files');

    $path = manualOriginal($enrollment);

    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.store', manualRoute($enrollment)), ['path' => $path, 'name' => 'DSC_1.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('path');

    expect(Photo::query()->count())->toBe(0)
        ->and(Media::disk()->exists($path))->toBeFalse();
});

test('a photographer who has not accepted the shared discount gets no photos', function () {
    $enrollment = manualEnrollment(['max_shared_discount_bps' => 1000]);

    $this->actingAs($this->super)
        ->get(route('admin.events.photos.create', ['event' => $enrollment->event, 'photographer' => $enrollment->user_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('photographer.blockedReason', 'El fotógrafo tiene que aceptar primero el descuento compartido del evento.'));

    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.upload-urls', manualRoute($enrollment)), ['files' => manualFiles(1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('files');
});

test('a path of another photographer is not confirmed', function () {
    $enrollment = manualEnrollment();
    $other = EventPhotographer::factory()->for($enrollment->event)->create();

    $this->actingAs($this->super)
        ->postJson(route('admin.events.photos.store', manualRoute($enrollment)), ['path' => manualOriginal($other), 'name' => 'DSC_1.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('path');

    expect(Photo::query()->count())->toBe(0);
});

test('the uploader lists the approved photographers and the chosen one', function () {
    $enrollment = manualEnrollment();
    $enrollment->photographer->forceFill(['name' => 'Zoe Foto'])->save();
    $enrollment->forceFill(['photos_count' => 3])->save();
    $first = EventPhotographer::factory()->for($enrollment->event)->create();
    $first->photographer->forceFill(['name' => 'Ana Lente'])->save();
    EventPhotographer::factory()->for($enrollment->event)->pending()->create();
    Photo::factory()->uploadedBy($enrollment)->ready()->create(['original_name' => 'DSC_9.jpg', 'size_bytes' => 5000]);

    $this->actingAs($this->super)
        ->get(route('admin.events.photos.create', ['event' => $enrollment->event, 'photographer' => $enrollment->user_id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/events/upload')
            ->where('uploadClosed', true)
            ->has('photographers', 2)
            ->where('photographers.0.name', 'Ana Lente')
            ->where('photographers.1.name', 'Zoe Foto')
            ->where('photographers.1.photos', 3)
            ->where('photographer.id', $enrollment->user_id)
            ->where('photographer.blockedReason', null)
            ->where('photographer.quota.used', 3)
            ->where('photographer.uploaded', [['name' => 'DSC_9.jpg', 'size' => 5000]]));

    // Sin elegir, o con alguien que no es del evento, no hay fotógrafo.
    $this->actingAs($this->super)
        ->get(route('admin.events.photos.create', ['event' => $enrollment->event, 'photographer' => $this->super->id]))
        ->assertInertia(fn (Assert $page) => $page->where('photographer', null));
});

test('only the super admin sees the button in the sales of the event', function () {
    $enrollment = manualEnrollment();

    $this->actingAs($this->super)
        ->get(route('admin.sales.events.show', $enrollment->event))
        ->assertInertia(fn (Assert $page) => $page->where('canUploadPhotos', true));

    $this->actingAs(User::factory()->create()->assignRole(Role::Admin))
        ->get(route('admin.sales.events.show', $enrollment->event))
        ->assertInertia(fn (Assert $page) => $page->where('canUploadPhotos', false));
});
