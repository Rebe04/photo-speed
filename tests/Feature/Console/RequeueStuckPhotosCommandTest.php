<?php

use App\Console\Commands\RequeueStuckPhotos;
use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Jobs\IndexFacesJob;
use App\Jobs\ProcessPhotoJob;
use App\Models\Photo;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

function stuckPhoto(PhotoStatus $status, int $minutes = RequeueStuckPhotos::STUCK_AFTER_MINUTES, array $attributes = []): Photo
{
    $photo = Photo::factory()->processed()->create(['status' => $status, ...$attributes]);
    $photo->forceFill(['updated_at' => now()->subMinutes($minutes)])->saveQuietly();

    return $photo;
}

test('it requeues each stuck photo in the job of its step', function () {
    $uploaded = stuckPhoto(PhotoStatus::Uploaded);
    $processed = stuckPhoto(PhotoStatus::Processed);
    $ready = stuckPhoto(PhotoStatus::Ready);

    $this->artisan('photos:requeue-stuck')
        ->expectsOutputToContain('1 fotos para procesar, 1 para leer sus dorsales y 1 para registrar sus caras')
        ->assertSuccessful();

    Queue::assertPushed(ProcessPhotoJob::class, 1);
    Queue::assertPushedOn('images', ProcessPhotoJob::class, fn (ProcessPhotoJob $job): bool => $job->photo->is($uploaded));
    Queue::assertPushed(DetectBibsJob::class, 1);
    Queue::assertPushedOn('images', DetectBibsJob::class, fn (DetectBibsJob $job): bool => $job->photo->is($processed));
    Queue::assertPushed(IndexFacesJob::class, 1);
    Queue::assertPushedOn('images', IndexFacesJob::class, fn (IndexFacesJob $job): bool => $job->photo->is($ready));
});

test('it leaves alone the photos that moved recently', function (PhotoStatus $status) {
    stuckPhoto($status, RequeueStuckPhotos::STUCK_AFTER_MINUTES - 1);

    $this->artisan('photos:requeue-stuck')->assertSuccessful();

    Queue::assertNothingPushed();
})->with([PhotoStatus::Uploaded, PhotoStatus::Processed, PhotoStatus::Ready]);

test('it leaves alone the photos that are not waiting for the pipeline', function (PhotoStatus $status) {
    stuckPhoto($status, 60);

    $this->artisan('photos:requeue-stuck')->assertSuccessful();

    Queue::assertNothingPushed();
})->with([PhotoStatus::Failed, PhotoStatus::Duplicate, PhotoStatus::Hidden]);

test('it leaves alone the ready photos that already have their faces', function () {
    stuckPhoto(PhotoStatus::Ready, 60, ['faces_indexed_at' => now()->subHour()]);

    $this->artisan('photos:requeue-stuck')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('it does not queue a second job for a photo still waiting in the queue', function () {
    stuckPhoto(PhotoStatus::Uploaded);
    stuckPhoto(PhotoStatus::Processed);
    stuckPhoto(PhotoStatus::Ready);

    $this->artisan('photos:requeue-stuck')->assertSuccessful();
    $this->artisan('photos:requeue-stuck')->assertSuccessful();

    Queue::assertPushed(ProcessPhotoJob::class, 1);
    Queue::assertPushed(DetectBibsJob::class, 1);
    Queue::assertPushed(IndexFacesJob::class, 1);
});

test('it can be limited to one event', function () {
    $stuck = stuckPhoto(PhotoStatus::Processed);
    stuckPhoto(PhotoStatus::Processed);

    $this->artisan('photos:requeue-stuck', ['event' => $stuck->event->slug])->assertSuccessful();

    Queue::assertPushed(DetectBibsJob::class, 1);
    Queue::assertPushed(DetectBibsJob::class, fn (DetectBibsJob $job): bool => $job->photo->is($stuck));
});

test('it fails when the event does not exist', function () {
    $this->artisan('photos:requeue-stuck', ['event' => 'no-existe'])->assertFailed();

    Queue::assertNothingPushed();
});

test('it runs every ten minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'photos:requeue-stuck'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/10 * * * *');
});
