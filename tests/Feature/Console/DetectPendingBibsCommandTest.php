<?php

use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Models\Photo;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

test('it queues the bib reading of the photos left in processed', function () {
    $pending = Photo::factory()->processed()->create();
    Photo::factory()->create(['status' => PhotoStatus::Uploaded]);
    Photo::factory()->processed()->create(['status' => PhotoStatus::Ready]);

    $this->artisan('photos:detect-bibs')
        ->expectsOutputToContain('1 fotos')
        ->assertSuccessful();

    Queue::assertPushed(DetectBibsJob::class, 1);
    Queue::assertPushedOn('images', DetectBibsJob::class, fn (DetectBibsJob $job): bool => $job->photo->is($pending));
});

test('it can be limited to one event', function () {
    $pending = Photo::factory()->processed()->create();
    Photo::factory()->processed()->create();

    $this->artisan('photos:detect-bibs', ['event' => $pending->event->slug])->assertSuccessful();

    Queue::assertPushed(DetectBibsJob::class, 1);
    Queue::assertPushed(DetectBibsJob::class, fn (DetectBibsJob $job): bool => $job->photo->is($pending));
});

test('it fails when the event does not exist', function () {
    $this->artisan('photos:detect-bibs', ['event' => 'no-existe'])->assertFailed();

    Queue::assertNothingPushed();
});
