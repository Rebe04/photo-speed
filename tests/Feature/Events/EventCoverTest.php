<?php

use App\Enums\CoverStatus;
use App\Enums\Role;
use App\Jobs\ProcessEventCover;
use App\Models\Event;
use App\Models\User;
use App\Support\EventCover;
use App\Support\Media;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Media::diskName());

    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create();
});

function jpeg(int $width, int $height): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#8E8C87'));
    $image->setImageFormat('jpeg');

    return $image->getImageBlob();
}

function uploadPathFor(Event $event, string $extension = 'jpg'): string
{
    return EventCover::uploadPath($event, '2f1c7a1e-5b0d-4d4c-9a49-6a1f0f3b9e21', $extension);
}

test('the organizer gets a presigned URL for this event only', function () {
    $response = $this->actingAs($this->organizer)
        ->postJson(route('organizer.events.cover.upload-url', $this->event), [
            'content_type' => 'image/jpeg',
            'size' => 3_000_000,
        ])
        ->assertOk()
        ->assertJsonStructure(['path', 'url', 'headers']);

    expect(EventCover::isUploadPathFor($this->event, $response->json('path')))->toBeTrue()
        ->and($response->json('path'))->toEndWith('.jpg');
});

test('the presigned URL is refused for files that are not photos or weigh too much', function (array $payload, string $field) {
    $this->actingAs($this->organizer)
        ->postJson(route('organizer.events.cover.upload-url', $this->event), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'pdf' => [['content_type' => 'application/pdf', 'size' => 1000], 'content_type'],
    'heic' => [['content_type' => 'image/heic', 'size' => 1000], 'content_type'],
    'too heavy' => [['content_type' => 'image/jpeg', 'size' => EventCover::MAX_BYTES + 1], 'size'],
]);

test('other organizers cannot upload a cover', function () {
    $other = User::factory()->create()->assignRole(Role::Organizer);

    $this->actingAs($other)
        ->postJson(route('organizer.events.cover.upload-url', $this->event), ['content_type' => 'image/jpeg', 'size' => 1000])
        ->assertForbidden();

    $this->actingAs($other)
        ->post(route('organizer.events.cover.store', $this->event), ['path' => uploadPathFor($this->event)])
        ->assertForbidden();
});

test('confirming queues the processing and keeps the event in processing', function () {
    Queue::fake();
    $path = uploadPathFor($this->event);
    Media::disk()->put($path, jpeg(1600, 1067));

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.cover.store', $this->event), ['path' => $path])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.edit', $this->event));

    $this->event->refresh();

    expect($this->event->cover_status)->toBe(CoverStatus::Processing)
        ->and($this->event->cover_upload_path)->toBe($path);

    Queue::assertPushedOn('images', ProcessEventCover::class, fn (ProcessEventCover $job) => $job->uploadPath === $path);
});

test('a path from another event or with another shape is refused', function (Closure $path) {
    Queue::fake();
    $other = Event::factory()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.cover.store', $this->event), ['path' => $path($this->event, $other)])
        ->assertSessionHasErrors('path');

    Queue::assertNothingPushed();
})->with([
    'another event' => [fn (Event $event, Event $other) => uploadPathFor($other)],
    'outside uploads' => [fn (Event $event) => "events/{$event->id}/cover/abc-720.webp"],
    'path traversal' => [fn (Event $event) => "events/{$event->id}/cover/uploads/../../../../.env"],
]);

test('confirming a file that never arrived asks to try again', function () {
    Queue::fake();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.cover.store', $this->event), ['path' => uploadPathFor($this->event)])
        ->assertSessionHasErrors('cover');

    Queue::assertNothingPushed();
});

test('the processing makes public WebP versions and drops the upload', function () {
    $path = uploadPathFor($this->event);
    Media::disk()->put($path, jpeg(1600, 1067));
    $this->event->forceFill(['cover_upload_path' => $path, 'cover_status' => CoverStatus::Processing])->save();

    ProcessEventCover::dispatchSync($this->event, $path);

    $event = $this->event->fresh();
    $disk = Storage::disk(Media::diskName());

    expect($event->cover_status)->toBe(CoverStatus::Ready)
        ->and($event->cover_upload_path)->toBeNull()
        ->and($event->cover_width)->toBe(1600)
        ->and($event->cover_height)->toBe(1067)
        ->and($event->cover_path)->toStartWith("events/{$event->id}/cover/");

    foreach ([360, 540, 720, 1080, 1440] as $width) {
        $disk->assertExists(EventCover::variantPath($event->cover_path, $width));
    }

    $disk->assertMissing($path);
    expect(getimagesizefromstring((string) $disk->get(EventCover::variantPath($event->cover_path, 720)))[0])->toBe(720);
});

test('a new cover replaces the previous one and deletes its versions', function () {
    $this->event->forceFill(['cover_path' => "events/{$this->event->id}/cover/old", 'cover_width' => 1600, 'cover_height' => 1067])->save();
    Media::disk()->put("events/{$this->event->id}/cover/old-720.webp", 'old');

    $path = uploadPathFor($this->event);
    Media::disk()->put($path, jpeg(1300, 900));
    $this->event->forceFill(['cover_upload_path' => $path, 'cover_status' => CoverStatus::Processing])->save();

    ProcessEventCover::dispatchSync($this->event, $path);

    expect($this->event->fresh()->cover_path)->not->toBe("events/{$this->event->id}/cover/old");
    Storage::disk(Media::diskName())->assertMissing("events/{$this->event->id}/cover/old-720.webp");
});

test('an upload that was replaced by a newer one is only discarded', function () {
    $stale = uploadPathFor($this->event);
    Media::disk()->put($stale, jpeg(1600, 1067));
    $this->event->forceFill(['cover_upload_path' => 'events/x/newer.jpg', 'cover_status' => CoverStatus::Processing])->save();

    ProcessEventCover::dispatchSync($this->event, $stale);

    $event = $this->event->fresh();

    expect($event->cover_path)->toBeNull()
        ->and($event->cover_status)->toBe(CoverStatus::Processing);
    Storage::disk(Media::diskName())->assertMissing($stale);
});

test('a file that is not an image, or is too small, leaves the cover as failed', function (Closure $contents) {
    $path = uploadPathFor($this->event);
    Media::disk()->put($path, $contents());
    $this->event->forceFill(['cover_upload_path' => $path, 'cover_status' => CoverStatus::Processing])->save();

    ProcessEventCover::dispatchSync($this->event, $path);

    $event = $this->event->fresh();

    expect($event->cover_status)->toBe(CoverStatus::Failed)
        ->and($event->cover_upload_path)->toBeNull()
        ->and($event->cover_path)->toBeNull();
    Storage::disk(Media::diskName())->assertMissing($path);
})->with([
    'not an image' => [fn () => 'esto no es una foto'],
    'too small' => [fn () => jpeg(800, 600)],
]);

test('the processed cover reaches the edit page with srcset and credit', function () {
    $this->event->forceFill([
        'cover_path' => "events/{$this->event->id}/cover/abc",
        'cover_width' => 1300,
        'cover_height' => 867,
        'cover_credit' => 'Esteban Benítez',
        'cover_status' => CoverStatus::Ready,
    ])->save();

    $picture = EventCover::picture($this->event);

    expect($picture['maxWidth'])->toBe(1080)
        ->and($picture['srcSet'])->toContain('abc-360.webp 360w')
        ->and($picture['srcSet'])->not->toContain('1440w')
        ->and($picture['credit'])->toBe(['author' => 'Esteban Benítez'])
        ->and($picture['alt'])->toBe("Portada de {$this->event->name}");
});
