<?php

use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Jobs\ProcessPhotoJob;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Support\EventPhoto;
use App\Support\Images;
use App\Support\Media;
use App\Support\PerceptualHash;
use App\Support\Watermark;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToReadFile;
use Tests\Support\FakeJpeg;

const CAMERA_EXIF = [
    'make' => 'SONY',
    'model' => 'ZV-E10',
    'exposure' => [1, 1000],
    'fnumber' => [28, 10],
    'iso' => 400,
    'focal' => [85, 1],
    'takenAt' => '2026:11:15 07:12:33',
    'subsec' => '45',
];

/**
 * Foto confirmada (en `uploaded`) de un fotógrafo aprobado, con su original
 * en el disco y su cupo cobrado, como la deja ConfirmPhotoUpload.
 */
function uploadedPhoto(string $jpeg, ?EventPhotographer $enrollment = null): Photo
{
    $enrollment ??= EventPhotographer::factory()
        ->for(Event::factory()->published(['max_photos_per_photographer' => 10]))
        ->create();

    $path = EventPhoto::originalPath($enrollment->event_id, $enrollment->user_id, (string) Str::uuid());
    Media::disk()->put($path, $jpeg);
    $enrollment->increment('photos_count');

    return Photo::factory()->uploadedBy($enrollment)->create([
        'original_path' => $path,
        'size_bytes' => strlen($jpeg),
    ]);
}

function processPhoto(Photo $photo): Photo
{
    ProcessPhotoJob::dispatchSync($photo);

    return $photo->refresh();
}

function enrollmentOf(Photo $photo): EventPhotographer
{
    return EventPhotographer::query()->where('event_id', $photo->event_id)->where('user_id', $photo->photographer_id)->sole();
}

/**
 * @return array{int, int}
 */
function storedSize(string $path): array
{
    $image = new Imagick;
    $image->readImageBlob((string) Media::disk()->get($path));

    return [$image->getImageWidth(), $image->getImageHeight()];
}

function colorDeviation(string $path): float
{
    $image = new Imagick;
    $image->readImageBlob((string) Media::disk()->get($path));

    return $image->getImageChannelStatistics()[Imagick::CHANNEL_RED]['standardDeviation'];
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    // La lectura de dorsales tiene sus propios tests (DetectBibsJobTest).
    Queue::fake([DetectBibsJob::class]);
});

test('a photo gets its EXIF, phash, thumb, watermarked previews and OCR version', function () {
    $photo = processPhoto(uploadedPhoto(FakeJpeg::make(3000, 2000, exif: CAMERA_EXIF)));
    $disk = Storage::disk(Media::diskName());
    $base = EventPhoto::derivativeBase($photo->original_path);

    expect($photo->status)->toBe(PhotoStatus::Processed)
        ->and($photo->width)->toBe(3000)
        ->and($photo->height)->toBe(2000)
        ->and($photo->phash)->toMatch('/^[0-9a-f]{16}$/')
        ->and($photo->taken_at->format('Y-m-d H:i:s'))->toBe('2026-11-15 07:12:33')
        ->and($photo->taken_at->timezone->getName())->toBe('America/Bogota')
        ->and($photo->exif)->toMatchArray([
            'aperture' => 'f/2.8',
            'shutter' => '1/1000 s',
            'iso' => 400,
            'focalLength' => '85 mm',
            'camera' => 'Sony ZV-E10',
            'takenAt' => '2026-11-15T07:12:33',
            'subsec' => '45',
        ])
        ->and($photo->thumb_path)->toBe(EventPhoto::thumbPath($base))
        ->and($photo->preview_path)->toBe($base)
        ->and($photo->ocr_path)->toBe(EventPhoto::ocrPath($photo->original_path));

    expect(storedSize($photo->thumb_path))->toBe([600, 400])
        ->and(storedSize(EventPhoto::previewPath($base, 480)))->toBe([480, 320])
        ->and(storedSize(EventPhoto::previewPath($base, 800)))->toBe([800, 533])
        ->and(storedSize(EventPhoto::previewPath($base, 1200)))->toBe([1200, 800])
        ->and(storedSize($photo->ocr_path))->toBe([1920, 1280]);

    // Las versiones públicas son públicas; la de dorsales y el original, no.
    expect($disk->getVisibility($photo->thumb_path))->toBe('public')
        ->and($disk->getVisibility(EventPhoto::previewPath($base, 1200)))->toBe('public')
        ->and($disk->getVisibility($photo->ocr_path))->toBe('private');

    $disk->assertExists($photo->original_path);
});

test('the public versions carry no camera metadata', function () {
    $photo = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, exif: CAMERA_EXIF)));

    foreach ([$photo->thumb_path, EventPhoto::previewPath($photo->preview_path, 1200), $photo->ocr_path] as $path) {
        $image = new Imagick;
        $image->readImageBlob((string) Media::disk()->get($path));

        expect($image->getImageProperties('exif:*'))->toBe([]);
    }
});

test('only the previews carry the watermark', function () {
    $photo = processPhoto(uploadedPhoto(FakeJpeg::flat(1600, 1200)));

    expect(colorDeviation($photo->thumb_path))->toBeLessThan(0.01)
        ->and(colorDeviation($photo->ocr_path))->toBeLessThan(0.01);

    foreach (EventPhoto::PREVIEW_SIZES as $size) {
        expect(colorDeviation(EventPhoto::previewPath($photo->preview_path, $size)))->toBeGreaterThan(0.03);
    }
});

test('the watermark uses the text of the event and changes from photo to photo', function () {
    $previewOf = fn (Photo $photo): string => (string) Media::disk()->get(EventPhoto::previewPath($photo->preview_path, 800));

    $first = processPhoto(uploadedPhoto(FakeJpeg::flat(1200, 800)));
    $second = processPhoto(uploadedPhoto(FakeJpeg::flat(1200, 800, '#5A5A5A'), enrollmentOf($first)));

    // Reprocesar la misma foto da la misma marca.
    $before = $previewOf($first);
    $first->forceFill(['status' => PhotoStatus::Uploaded])->save();
    processPhoto($first);
    $after = $previewOf($first);

    $first->event->rules->update(['watermark_text' => 'Media Maratón del Meta']);
    $first->forceFill(['status' => PhotoStatus::Uploaded])->save();
    processPhoto($first);

    expect($after)->toBe($before)
        ->and($previewOf($first))->not->toBe($before)
        ->and($previewOf($second))->not->toBe($before);
});

test('the watermark depends on the text and the seed, and repeats with the same ones', function () {
    $mark = function (string $text, int $seed): string {
        $image = Images::manager()->decodeBinary(FakeJpeg::flat(1200, 800));
        Watermark::apply($image, $text, $seed);
        // Los píxeles, no el PNG: ImageMagick le escribe la hora (tIME) y cambia de un segundo a otro.
        $native = $image->core()->native();
        $native->setImageFormat('rgba');

        return $native->getImageBlob();
    };

    expect($mark('PhotoSpeed', 1))->toBe($mark('PhotoSpeed', 1))
        ->not->toBe($mark('PhotoSpeed', 2))
        ->not->toBe($mark('Media Maratón del Meta', 1));
});

test('photos smaller than every preview size get one preview of their own size', function () {
    $photo = processPhoto(uploadedPhoto(FakeJpeg::make(400, 300)));

    expect(storedSize(EventPhoto::previewPath($photo->preview_path, 400)))->toBe([400, 300])
        ->and(storedSize($photo->thumb_path))->toBe([400, 300]);
});

test('a photo turned by the camera keeps its real orientation', function () {
    $photo = processPhoto(uploadedPhoto(FakeJpeg::make(1500, 1000, exif: ['orientation' => 6])));

    expect([$photo->width, $photo->height])->toBe([1000, 1500])
        ->and(storedSize($photo->thumb_path))->toBe([400, 600])
        ->and(storedSize(EventPhoto::previewPath($photo->preview_path, 1200)))->toBe([800, 1200]);
});

test('the same photo uploaded twice by a photographer is discarded and frees its quota', function () {
    $first = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 3, exif: CAMERA_EXIF)));
    // Otra copia del mismo archivo, recomprimida (por ejemplo, exportada otra vez).
    $copy = uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 3, exif: CAMERA_EXIF, quality: 80), enrollmentOf($first));

    expect(enrollmentOf($first)->photos_count)->toBe(2);

    $copy = processPhoto($copy);

    expect($copy->status)->toBe(PhotoStatus::Duplicate)
        ->and($copy->thumb_path)->toBeNull()
        ->and($copy->preview_path)->toBeNull()
        ->and(enrollmentOf($first)->photos_count)->toBe(1)
        ->and($first->refresh()->status)->toBe(PhotoStatus::Processed);

    $base = EventPhoto::derivativeBase($copy->original_path);

    Storage::disk(Media::diskName())
        ->assertMissing($copy->original_path)
        ->assertMissing(EventPhoto::thumbPath($base))
        ->assertMissing(EventPhoto::previewPath($base, 1200))
        ->assertMissing(EventPhoto::ocrPath($copy->original_path))
        ->assertExists($first->original_path);
});

test('frames of a burst look alike but are not duplicates', function () {
    $first = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 3, exif: CAMERA_EXIF)));
    $next = processPhoto(uploadedPhoto(
        FakeJpeg::make(1600, 1200, seed: 3, exif: [...CAMERA_EXIF, 'subsec' => '55']),
        enrollmentOf($first),
    ));

    expect(PerceptualHash::distance($first->phash, $next->phash))->toBeLessThanOrEqual(ProcessPhotoJob::DUPLICATE_DISTANCE)
        ->and($next->status)->toBe(PhotoStatus::Processed)
        ->and(enrollmentOf($first)->photos_count)->toBe(2);
});

test('different photos taken in the same instant are not duplicates', function () {
    $first = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 3, exif: CAMERA_EXIF)));
    $other = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 4, exif: CAMERA_EXIF), enrollmentOf($first)));

    expect(PerceptualHash::distance($first->phash, $other->phash))->toBeGreaterThan(ProcessPhotoJob::DUPLICATE_DISTANCE)
        ->and($other->status)->toBe(PhotoStatus::Processed);
});

test('photos without EXIF are duplicates only when they look the same', function () {
    $first = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 3)));
    $copy = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 3), enrollmentOf($first)));
    $other = processPhoto(uploadedPhoto(FakeJpeg::make(1600, 1200, seed: 4), enrollmentOf($first)));

    expect($copy->status)->toBe(PhotoStatus::Duplicate)
        ->and($other->status)->toBe(PhotoStatus::Processed);
});

test('the same photo from another photographer or in another event is not a duplicate', function () {
    $jpeg = FakeJpeg::make(1600, 1200, seed: 3, exif: CAMERA_EXIF);
    $first = processPhoto(uploadedPhoto($jpeg));

    $colleague = EventPhotographer::factory()->for($first->event)->create();
    $otherEvent = EventPhotographer::factory()
        ->for(Event::factory()->published())
        ->by($first->photographer)
        ->create();

    expect(processPhoto(uploadedPhoto($jpeg, $colleague))->status)->toBe(PhotoStatus::Processed)
        ->and(processPhoto(uploadedPhoto($jpeg, $otherEvent))->status)->toBe(PhotoStatus::Processed);
});

test('a duplicate is not compared with photos that failed or were discarded', function () {
    $jpeg = FakeJpeg::make(1600, 1200, seed: 3, exif: CAMERA_EXIF);
    $discarded = processPhoto(uploadedPhoto($jpeg));
    $discarded->forceFill(['status' => PhotoStatus::Failed])->save();

    expect(processPhoto(uploadedPhoto($jpeg, enrollmentOf($discarded)))->status)->toBe(PhotoStatus::Processed);
});

test('a file that is not a readable JPEG fails, frees its quota and keeps the original', function (string $content) {
    $photo = processPhoto(uploadedPhoto($content));

    expect($photo->status)->toBe(PhotoStatus::Failed)
        ->and($photo->thumb_path)->toBeNull()
        ->and(enrollmentOf($photo)->photos_count)->toBe(0);

    Storage::disk(Media::diskName())->assertExists($photo->original_path);
})->with([
    'not an image' => ['not a photo'],
    'a PNG' => [function (): string {
        $image = new Imagick;
        $image->newImage(800, 600, new ImagickPixel('white'));
        $image->setImageFormat('png');

        return $image->getImageBlob();
    }],
    'an SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" width="800" height="600"><rect width="800" height="600"/></svg>'],
]);

test('only photos waiting in uploaded are processed', function (PhotoStatus $status) {
    $photo = uploadedPhoto(FakeJpeg::make(800, 600));
    $photo->forceFill(['status' => $status])->save();

    expect(processPhoto($photo)->status)->toBe($status)
        ->and($photo->thumb_path)->toBeNull()
        ->and(enrollmentOf($photo)->photos_count)->toBe(1);
})->with([PhotoStatus::Processed, PhotoStatus::Ready, PhotoStatus::Duplicate, PhotoStatus::Failed, PhotoStatus::Hidden]);

test('a missing original is retried instead of failing the photo', function () {
    $photo = uploadedPhoto(FakeJpeg::make(800, 600));
    Media::disk()->delete($photo->original_path);

    // La cola sync falla el job al primer error; con un worker, se reintenta.
    expect(fn () => (new ProcessPhotoJob($photo))->handle())->toThrow(UnableToReadFile::class)
        ->and($photo->refresh()->status)->toBe(PhotoStatus::Uploaded);
});

test('when the retries run out the photo stays uploaded with its quota to be requeued', function () {
    $photo = uploadedPhoto(FakeJpeg::make(800, 600));
    Media::disk()->delete($photo->original_path);

    // La cola sync falla el job del todo al primer error, como al agotar los reintentos.
    expect(fn () => ProcessPhotoJob::dispatchSync($photo))->toThrow(UnableToReadFile::class)
        ->and($photo->refresh()->status)->toBe(PhotoStatus::Uploaded)
        ->and(enrollmentOf($photo)->photos_count)->toBe(1);
});

test('the job runs on the images queue', function () {
    Queue::fake();

    ProcessPhotoJob::dispatch(uploadedPhoto(FakeJpeg::make(800, 600)));

    Queue::assertPushedOn('images', ProcessPhotoJob::class);
});

test('a processed photo goes on to the bib reading', function () {
    $photo = processPhoto(uploadedPhoto(FakeJpeg::make(800, 600)));

    Queue::assertPushedOn('images', DetectBibsJob::class, fn (DetectBibsJob $job): bool => $job->photo->is($photo));
});

test('a discarded photo is not sent to the bib reading', function () {
    $jpeg = FakeJpeg::make(800, 600, exif: CAMERA_EXIF);
    $first = processPhoto(uploadedPhoto($jpeg));
    $duplicate = processPhoto(uploadedPhoto($jpeg, enrollmentOf($first)));
    $unreadable = processPhoto(uploadedPhoto('not a jpeg'));

    expect($duplicate->status)->toBe(PhotoStatus::Duplicate)
        ->and($unreadable->status)->toBe(PhotoStatus::Failed);
    Queue::assertPushed(DetectBibsJob::class, 1);
});
