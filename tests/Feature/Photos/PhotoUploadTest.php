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

/**
 * Fotógrafo aprobado en un evento publicado del 15 de noviembre de 2026 a
 * las 6:00 a. m., con subida hasta el 18 de noviembre (EventRuleFactory).
 *
 * @param  array<string, mixed>  $rules
 */
function approvedEnrollment(array $rules = []): EventPhotographer
{
    $event = Event::factory()->published($rules)->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00']);

    return EventPhotographer::factory()->for($event)->create();
}

/**
 * Lo que el navegador deja en el disco con la URL prefirmada, subido en ese
 * momento (por defecto, ahora).
 */
function putOriginal(EventPhotographer $enrollment, ?CarbonImmutable $uploadedAt = null, int $bytes = 1024): string
{
    $path = EventPhoto::originalPath($enrollment->event_id, $enrollment->user_id, (string) Str::uuid());
    Media::disk()->put($path, str_repeat('x', $bytes));
    touch(Storage::disk(Media::diskName())->path($path), ($uploadedAt ?? now())->getTimestamp());

    return $path;
}

/**
 * @return list<array{name: string, content_type: string, size: int}>
 */
function photoFiles(int $count): array
{
    return array_map(
        fn (int $i): array => ['name' => "IMG_{$i}.jpg", 'content_type' => 'image/jpeg', 'size' => 12_000_000],
        range(1, $count),
    );
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));
});

test('an approved photographer gets a presigned URL for each photo of the batch', function () {
    $enrollment = approvedEnrollment();

    $response = $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(2)])
        ->assertOk()
        ->assertJsonCount(2, 'uploads')
        ->assertJsonPath('uploads.0.name', 'IMG_1.jpg')
        ->assertJsonPath('photosLeft', null)
        ->assertJsonStructure(['uploads' => [['name', 'path', 'url', 'headers']]]);

    foreach ($response->json('uploads') as $upload) {
        expect(EventPhoto::isOriginalPathFor($enrollment->event_id, $enrollment->user_id, $upload['path']))->toBeTrue();
    }

    expect($response->json('uploads.0.path'))->not->toBe($response->json('uploads.1.path'));
});

test('the batch is refused when its files are not JPG photos, weigh too much or are too many', function (array $files, string $field) {
    $enrollment = approvedEnrollment();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => $files])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'empty' => [[], 'files'],
    'png' => [[['name' => 'a.png', 'content_type' => 'image/png', 'size' => 1000]], 'files.0.content_type'],
    'heic' => [[['name' => 'a.heic', 'content_type' => 'image/heic', 'size' => 1000]], 'files.0.content_type'],
    'too heavy' => [[['name' => 'a.jpg', 'content_type' => 'image/jpeg', 'size' => EventPhoto::MAX_BYTES + 1]], 'files.0.size'],
    'too many' => [photoFiles(EventPhoto::BATCH_SIZE + 1), 'files'],
]);

test('only photographers approved in the event can upload', function (Closure $makeUser) {
    $enrollment = approvedEnrollment();
    $user = $makeUser($enrollment->event);

    $this->actingAs($user)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), [
            'path' => EventPhoto::originalPath($enrollment->event_id, $user->id, (string) Str::uuid()),
            'name' => 'IMG_1.jpg',
        ])
        ->assertForbidden();
})->with([
    'pending' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->pending()->create()->photographer],
    'rejected' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->rejected()->create()->photographer],
    'not enrolled' => [fn (): User => EventPhotographer::factory()->create()->photographer],
    'approved but no longer a photographer' => [fn (Event $event): User => EventPhotographer::factory()->for($event)->create()->photographer->removeRole(Role::Photographer)],
]);

test('draft events do not exist for uploads', function () {
    $enrollment = approvedEnrollment();
    $enrollment->event->forceFill(['status' => EventStatus::Draft])->save();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertNotFound();
});

test('the organizer enrolled in their own event uploads like anyone else', function () {
    $enrollment = approvedEnrollment();
    $organizer = $enrollment->event->organizer->assignRole(Role::Photographer);
    EventPhotographer::factory()->for($enrollment->event)->by($organizer)->create();

    $this->actingAs($organizer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertOk();
});

test('uploads open at the start of the event and close at the end of the upload deadline', function (string $now, bool $open) {
    $enrollment = approvedEnrollment();
    $this->travelTo(CarbonImmutable::parse($now));

    $response = $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)]);

    $open ? $response->assertOk() : $response->assertUnprocessable()->assertJsonValidationErrors('files');
})->with([
    'the day before' => ['2026-11-14 18:00', false],
    'before the start' => ['2026-11-15 05:59:59', false],
    'at the start' => ['2026-11-15 06:00', true],
    'last second of the deadline' => ['2026-11-18 23:59:59', true],
    'after the deadline' => ['2026-11-19 00:00', false],
]);

test('before the start the photographer is told when uploads open', function () {
    $enrollment = approvedEnrollment();
    $this->travelTo(CarbonImmutable::parse('2026-11-15 05:00'));

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertJsonPath('errors.files.0', 'La subida abre el 15 de noviembre, 6:00 a. m., a la hora de inicio del evento.');
});

test('closed events do not take photos', function () {
    $enrollment = approvedEnrollment();
    $enrollment->event->forceFill(['status' => EventStatus::Closed])->save();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('files');
});

test('selling events still take photos until the deadline', function () {
    $enrollment = approvedEnrollment();
    $enrollment->event->forceFill(['status' => EventStatus::Selling])->save();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertOk();
});

test('a batch larger than the photos left is refused', function () {
    $enrollment = approvedEnrollment(['max_photos_per_photographer' => 10]);
    $enrollment->forceFill(['photos_count' => 7])->save();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(4)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['files' => 'Puedes subir 3 fotos más a este evento.']);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(3)])
        ->assertOk()
        ->assertJsonPath('photosLeft', 3);
});

test('a photographer at the limit gets no more URLs', function () {
    $enrollment = approvedEnrollment(['max_photos_per_photographer' => 10]);
    $enrollment->forceFill(['photos_count' => 10])->save();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertJsonValidationErrors(['files' => 'Ya llegaste al máximo de fotos de este evento.']);
});

test('confirming creates the photo and charges the quota', function () {
    $enrollment = approvedEnrollment(['max_photos_per_photographer' => 10]);
    $path = putOriginal($enrollment, bytes: 2048);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $path, 'name' => 'IMG_0420.jpg'])
        ->assertCreated()
        ->assertJsonPath('photo.name', 'IMG_0420.jpg')
        ->assertJsonPath('photo.status', 'uploaded')
        ->assertJsonPath('photosLeft', 9);

    $photo = Photo::query()->sole();

    expect($photo->event_id)->toBe($enrollment->event_id)
        ->and($photo->photographer_id)->toBe($enrollment->user_id)
        ->and($photo->original_path)->toBe($path)
        ->and($photo->original_name)->toBe('IMG_0420.jpg')
        ->and($photo->size_bytes)->toBe(2048)
        ->and($photo->status)->toBe(PhotoStatus::Uploaded)
        ->and($enrollment->refresh()->photos_count)->toBe(1);

    Queue::assertPushedOn('images', ProcessPhotoJob::class, fn (ProcessPhotoJob $job): bool => $job->photo->is($photo));
});

test('confirming the same photo twice does not duplicate it or charge the quota again', function () {
    $enrollment = approvedEnrollment();
    $path = putOriginal($enrollment);
    $confirm = fn () => $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $path, 'name' => 'IMG_1.jpg']);

    $first = $confirm()->assertCreated();
    $confirm()->assertOk()->assertJsonPath('photo.id', $first->json('photo.id'));

    expect(Photo::query()->count())->toBe(1)
        ->and($enrollment->refresh()->photos_count)->toBe(1);

    Queue::assertPushed(ProcessPhotoJob::class, 1);
});

test('a photo confirmed with the quota already full is deleted', function () {
    $enrollment = approvedEnrollment(['max_photos_per_photographer' => 1]);
    $first = putOriginal($enrollment);
    $second = putOriginal($enrollment);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $first, 'name' => 'IMG_1.jpg'])
        ->assertCreated()
        ->assertJsonPath('photosLeft', 0);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $second, 'name' => 'IMG_2.jpg'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['path' => 'Ya llegaste al máximo de fotos de este evento.']);

    Storage::disk(Media::diskName())->assertExists($first)->assertMissing($second);

    expect(Photo::query()->count())->toBe(1)
        ->and($enrollment->refresh()->photos_count)->toBe(1);

    Queue::assertPushed(ProcessPhotoJob::class, 1);
});

test('nobody confirms a file of another photographer or another event', function () {
    $enrollment = approvedEnrollment();
    $other = EventPhotographer::factory()->for($enrollment->event)->create();
    $otherEvent = EventPhotographer::factory()->by($enrollment->photographer)->create();

    foreach ([putOriginal($other), putOriginal($otherEvent), 'events/../secrets.jpg'] as $path) {
        $this->actingAs($enrollment->photographer)
            ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $path, 'name' => 'IMG_1.jpg'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('path');
    }

    expect(Photo::query()->exists())->toBeFalse();
});

test('a file that never arrived is not confirmed', function () {
    $enrollment = approvedEnrollment();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), [
            'path' => EventPhoto::originalPath($enrollment->event_id, $enrollment->user_id, (string) Str::uuid()),
            'name' => 'IMG_1.jpg',
        ])
        ->assertJsonValidationErrors(['path' => 'No encontramos la foto subida. Inténtalo de nuevo.']);

    expect($enrollment->refresh()->photos_count)->toBe(0);
});

test('a file that weighs too much is deleted', function () {
    $enrollment = approvedEnrollment();
    $path = putOriginal($enrollment);
    $handle = fopen(Storage::disk(Media::diskName())->path($path), 'r+');
    ftruncate($handle, EventPhoto::MAX_BYTES + 1);
    fclose($handle);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $path, 'name' => 'IMG_1.jpg'])
        ->assertJsonValidationErrors(['path' => 'Cada foto puede pesar hasta 40 MB.']);

    Storage::disk(Media::diskName())->assertMissing($path);
    expect(Photo::query()->exists())->toBeFalse();
});

test('what counts is when the file arrived, not when it is confirmed', function () {
    $enrollment = approvedEnrollment();
    $inTime = putOriginal($enrollment, CarbonImmutable::parse('2026-11-18 23:59:00'));
    $late = putOriginal($enrollment, CarbonImmutable::parse('2026-11-19 00:05:00'));
    $this->travelTo(CarbonImmutable::parse('2026-11-19 00:10'));

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $inTime, 'name' => 'IMG_1.jpg'])
        ->assertCreated();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => $late, 'name' => 'IMG_2.jpg'])
        ->assertJsonValidationErrors(['path' => 'Ya pasó la fecha límite de subida de este evento.']);

    Storage::disk(Media::diskName())->assertMissing($late);
    expect(Photo::query()->count())->toBe(1);
});

test('photos belong to their event and their photographer', function () {
    $enrollment = approvedEnrollment();
    $photo = Photo::factory()->uploadedBy($enrollment)->create();
    $loose = Photo::factory()->create();

    expect($enrollment->event->photos->modelKeys())->toBe([$photo->id])
        ->and($enrollment->photographer->photos->modelKeys())->toBe([$photo->id])
        ->and($loose->photographer->enrollments()->where('event_id', $loose->event_id)->exists())->toBeTrue()
        ->and(EventPhoto::isOriginalPathFor($loose->event_id, $loose->photographer_id, $loose->original_path))->toBeTrue();
});

test('confirming many photos does not use up the limit for new upload URLs', function () {
    // Antes, un solo contador por usuario: cada ~60 confirmaciones el
    // siguiente lote de URLs recibía un 429 y la subida se frenaba.
    $enrollment = approvedEnrollment();
    $this->actingAs($enrollment->photographer);

    foreach (range(1, 70) as $i) {
        $this->postJson(route('photographer.events.photos.store', $enrollment->event), ['path' => "nope-{$i}", 'name' => "IMG_{$i}.jpg"])
            ->assertStatus(422);
    }

    $this->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(12)])
        ->assertOk()
        ->assertJsonCount(12, 'uploads');
});

test('the upload URLs have their own limit per photographer and say when to retry', function () {
    $enrollment = approvedEnrollment();
    $other = EventPhotographer::factory()->for($enrollment->event)->create();

    foreach (range(1, 60) as $i) {
        $this->actingAs($enrollment->photographer)
            ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
            ->assertOk();
    }

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');

    // Otro fotógrafo del mismo evento sigue subiendo.
    $this->actingAs($other->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $enrollment->event), ['files' => photoFiles(1)])
        ->assertOk();
});
