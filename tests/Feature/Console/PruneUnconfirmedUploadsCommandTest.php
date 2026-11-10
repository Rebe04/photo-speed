<?php

use App\Console\Commands\PruneUnconfirmedUploads;
use App\Models\Event;
use App\Models\Photo;
use App\Models\User;
use App\Support\EventCover;
use App\Support\EventPhoto;
use App\Support\Media;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(fn () => Storage::fake(Media::diskName()));

/**
 * Un archivo en el disco de medios, escrito a esa hora.
 */
function uploadedAt(string $path, CarbonInterface $at): string
{
    $disk = Storage::disk(Media::diskName());
    $disk->put($path, 'jpeg');
    touch($disk->path($path), $at->getTimestamp());

    return $path;
}

function eventTakingUploads(array $rules = []): Event
{
    return Event::factory()->published([
        'upload_deadline' => now()->addDays(2)->endOfDay(),
        ...$rules,
    ])->create(['event_date' => now()->subDay()->toDateString()]);
}

test('it deletes the originals that were never confirmed after a day', function () {
    $event = eventTakingUploads();
    $photographer = User::factory()->create();
    $photo = Photo::factory()->create(['event_id' => $event->id, 'photographer_id' => $photographer->id]);
    $old = now()->subHours(PruneUnconfirmedUploads::AFTER_HOURS + 1);

    $confirmed = uploadedAt($photo->original_path, $old);
    $orphan = uploadedAt(EventPhoto::originalPath($photo->event_id, $photo->photographer_id, (string) Str::uuid()), $old);
    $recent = uploadedAt(EventPhoto::originalPath($photo->event_id, $photo->photographer_id, (string) Str::uuid()), now()->subHours(PruneUnconfirmedUploads::AFTER_HOURS - 1));
    // Las versiones públicas no son originales: no se miran.
    $thumb = uploadedAt(EventPhoto::thumbPath(EventPhoto::derivativeBase($orphan)), $old);

    $this->artisan('uploads:prune')
        ->expectsOutputToContain('Se borraron 1 originales, 0 portadas y 0 fotos del inicio sin confirmar.')
        ->assertSuccessful();

    Storage::disk(Media::diskName())->assertMissing($orphan);
    Storage::disk(Media::diskName())->assertExists([$confirmed, $recent, $thumb]);
});

test('it checks every photographer of the event', function () {
    $event = eventTakingUploads();
    $old = now()->subDays(2);
    $first = uploadedAt(EventPhoto::originalPath($event->id, 11, (string) Str::uuid()), $old);
    $second = uploadedAt(EventPhoto::originalPath($event->id, 12, (string) Str::uuid()), $old);

    $this->artisan('uploads:prune')->assertSuccessful();

    Storage::disk(Media::diskName())->assertMissing([$first, $second]);
});

test('it still checks an event a few days after its uploads close', function () {
    $event = eventTakingUploads(['upload_deadline' => now()->subDays(PruneUnconfirmedUploads::CLOSED_UPLOADS_DAYS - 1)]);
    $orphan = uploadedAt(EventPhoto::originalPath($event->id, 11, (string) Str::uuid()), now()->subDays(2));

    $this->artisan('uploads:prune')->assertSuccessful();

    Storage::disk(Media::diskName())->assertMissing($orphan);
});

test('it skips the events whose uploads closed long ago', function () {
    $event = eventTakingUploads(['upload_deadline' => now()->subDays(PruneUnconfirmedUploads::CLOSED_UPLOADS_DAYS + 1)]);
    $orphan = uploadedAt(EventPhoto::originalPath($event->id, 11, (string) Str::uuid()), now()->subDays(10));

    $this->artisan('uploads:prune')->assertSuccessful();

    Storage::disk(Media::diskName())->assertExists($orphan);
});

test('it deletes the cover uploads that were left behind', function () {
    $event = Event::factory()->create();
    $old = uploadedAt(EventCover::uploadPath($event, (string) Str::uuid(), 'jpg'), now()->subDays(30));
    $recent = uploadedAt(EventCover::uploadPath($event, (string) Str::uuid(), 'png'), now()->subMinutes(5));
    $variant = uploadedAt(EventCover::variantPath(EventCover::directory($event).'/abc', 720), now()->subDays(30));

    $this->artisan('uploads:prune')
        ->expectsOutputToContain('Se borraron 0 originales, 1 portadas y 0 fotos del inicio sin confirmar.')
        ->assertSuccessful();

    Storage::disk(Media::diskName())->assertMissing($old);
    Storage::disk(Media::diskName())->assertExists([$recent, $variant]);
});

test('it keeps the cover upload that still waits for its job', function () {
    $event = Event::factory()->create();
    $pending = uploadedAt(EventCover::uploadPath($event, (string) Str::uuid(), 'jpg'), now()->subDays(2));
    $event->forceFill(['cover_upload_path' => $pending])->save();

    $this->artisan('uploads:prune')->assertSuccessful();

    Storage::disk(Media::diskName())->assertExists($pending);
});

test('it is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'uploads:prune'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 4 * * *');
});
