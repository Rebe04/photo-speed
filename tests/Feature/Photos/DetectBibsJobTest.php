<?php

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Jobs\IndexFacesJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Support\Media;
use Aws\Rekognition\Exception\RekognitionException;
use Aws\Rekognition\RekognitionClient;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeRekognition;

/**
 * Foto en `processed`, con su versión para OCR en el disco, como la deja
 * ProcessPhotoJob.
 *
 * @param  array<string, mixed>  $rules
 */
function processedPhoto(array $rules = []): Photo
{
    $enrollment = EventPhotographer::factory()->for(Event::factory()->published($rules))->create();
    $photo = Photo::factory()->uploadedBy($enrollment)->processed()->create();
    Media::disk()->put((string) $photo->ocr_path, 'ocr-bytes');

    return $photo;
}

function detectBibs(Photo $photo): Photo
{
    DetectBibsJob::dispatchSync($photo);

    return $photo->refresh();
}

/**
 * @return array<string, string> dorsal => estado
 */
function bibsOf(Photo $photo): array
{
    return $photo->bibDetections()->orderBy('bib_number')->get()
        ->mapWithKeys(fn (BibDetection $detection): array => [$detection->bib_number => $detection->status->value])
        ->all();
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->rekognition = FakeRekognition::bind();
    // Las caras se prueban en IndexFacesJobTest.
    Queue::fake([IndexFacesJob::class]);
});

test('the bibs read on the OCR version are saved and the photo becomes ready', function () {
    $this->rekognition->detects([
        FakeRekognition::line('MEDIA MARATON 1234'),
        FakeRekognition::word('MEDIA'),
        FakeRekognition::word('1234', 97.346, ['left' => 0.31, 'top' => 0.52, 'width' => 0.12, 'height' => 0.07]),
    ]);

    $photo = detectBibs(processedPhoto());
    $detection = $photo->bibDetections()->sole();

    expect($photo->status)->toBe(PhotoStatus::Ready)
        ->and($detection->bib_number)->toBe('1234')
        ->and($detection->confidence)->toBe(9735)
        ->and($detection->bbox)->toEqual(['left' => 0.31, 'top' => 0.52, 'width' => 0.12, 'height' => 0.07])
        ->and($detection->source)->toBe(BibDetectionSource::Ocr)
        ->and($detection->status)->toBe(BibDetectionStatus::Confirmed);
});

test('it sends the OCR version, never the original, and asks for words from 60% up', function () {
    $this->rekognition->detects([]);

    detectBibs(processedPhoto());
    $command = $this->rekognition->lastCommand();

    expect($command?->getName())->toBe('DetectText')
        ->and($command['Image'])->toBe(['Bytes' => 'ocr-bytes'])
        ->and($command['Filters']['WordFilter']['MinConfidence'])->toEqual(60);
});

test('confident readings are confirmed, doubtful ones suggested and weak ones dropped', function () {
    $this->rekognition->detects([
        FakeRekognition::word('101', 80.0),
        FakeRekognition::word('102', 79.9),
        FakeRekognition::word('103', 60.0),
        FakeRekognition::word('104', 59.9),
    ]);

    expect(bibsOf(detectBibs(processedPhoto())))->toBe([
        '101' => 'confirmed',
        '102' => 'suggested',
        '103' => 'suggested',
    ]);
});

test('numbers outside the bib range of the event are dropped', function () {
    $this->rekognition->detects([
        FakeRekognition::word('42'),
        FakeRekognition::word('500'),
        FakeRekognition::word('2026'),
        FakeRekognition::word('0'),
    ]);

    expect(bibsOf(detectBibs(processedPhoto(['bib_min' => 1, 'bib_max' => 500]))))
        ->toBe(['42' => 'confirmed', '500' => 'confirmed']);
});

test('with zero padded bibs the shorter numbers are dropped and the read text is kept', function () {
    $this->rekognition->detects([
        FakeRekognition::word('006'),
        FakeRekognition::word('9'),
        FakeRekognition::word('42'),
        FakeRekognition::word('202'),
    ]);

    $photo = detectBibs(processedPhoto(['bib_min' => 1, 'bib_max' => 999, 'bib_digits' => 3]));

    expect(bibsOf($photo))->toBe(['202' => 'confirmed', '6' => 'confirmed'])
        ->and($photo->bibDetections()->orderBy('bib_number')->pluck('detected_text', 'bib_number')->all())->toBe(['202' => '202', '6' => '006']);
});

test('without a bib range it takes numbers of up to six digits', function () {
    $this->rekognition->detects([
        FakeRekognition::word('7'),
        FakeRekognition::word('123456'),
        FakeRekognition::word('3001234567'),
    ]);

    expect(bibsOf(detectBibs(processedPhoto())))->toBe(['123456' => 'confirmed', '7' => 'confirmed']);
});

test('only numbers count, without leading zeros or surrounding punctuation', function () {
    $this->rekognition->detects([
        FakeRekognition::word('0042'),
        FakeRekognition::word('#318.'),
        FakeRekognition::word('KM5'),
        FakeRekognition::word('10:45'),
        FakeRekognition::word('GATORADE'),
        FakeRekognition::line('777'),
    ]);

    expect(bibsOf(detectBibs(processedPhoto())))->toBe(['318' => 'confirmed', '42' => 'confirmed']);
});

test('a number read twice in the photo is saved once with its best reading', function () {
    $this->rekognition->detects([
        FakeRekognition::word('215', 70.0),
        FakeRekognition::word('215', 96.0, ['left' => 0.6]),
    ]);

    $detection = detectBibs(processedPhoto())->bibDetections()->sole();

    expect($detection->confidence)->toBe(9600)
        ->and($detection->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($detection->bbox['left'])->toBe(0.6);
});

test('a photo without a readable bib is ready with no bibs', function () {
    $this->rekognition->detects([FakeRekognition::word('FINISH')]);

    $photo = detectBibs(processedPhoto());

    expect($photo->status)->toBe(PhotoStatus::Ready)
        ->and($photo->bibDetections()->count())->toBe(0);
});

test('running again replaces the OCR readings and keeps the bibs set by hand', function () {
    $photo = processedPhoto();
    BibDetection::factory()->for($photo)->create(['bib_number' => '7']);
    BibDetection::factory()->for($photo)->manual()->create(['bib_number' => '42']);
    $this->rekognition->detects([FakeRekognition::word('42', 65.0), FakeRekognition::word('8')]);

    $photo = detectBibs($photo);

    expect(bibsOf($photo))->toBe(['42' => 'confirmed', '8' => 'confirmed'])
        ->and($photo->bibDetections()->where('bib_number', '42')->sole()->source)->toBe(BibDetectionSource::Manual);
});

test('only photos waiting in processed are read', function (PhotoStatus $status) {
    $photo = processedPhoto();
    $photo->forceFill(['status' => $status])->save();

    expect(detectBibs($photo)->status)->toBe($status)
        ->and($this->rekognition->lastCommand())->toBeNull();
})->with([PhotoStatus::Uploaded, PhotoStatus::Ready, PhotoStatus::Duplicate, PhotoStatus::Failed, PhotoStatus::Hidden]);

test('a photo whose job finds it gone is skipped', function () {
    $photo = processedPhoto();
    $job = new DetectBibsJob($photo);
    $photo->delete();

    $job->handle(app(RekognitionClient::class));

    expect($this->rekognition->lastCommand())->toBeNull();
});

test('when Rekognition fails the photo stays processed to be read again', function () {
    $this->rekognition->fails();
    $photo = processedPhoto();

    expect(fn () => DetectBibsJob::dispatchSync($photo))->toThrow(RekognitionException::class)
        ->and($photo->refresh()->status)->toBe(PhotoStatus::Processed)
        ->and($photo->bibDetections()->count())->toBe(0);
});

test('a missing OCR version leaves the photo processed', function () {
    $photo = processedPhoto();
    Media::disk()->delete((string) $photo->ocr_path);

    expect(fn () => DetectBibsJob::dispatchSync($photo))->toThrow(RuntimeException::class)
        ->and($photo->refresh()->status)->toBe(PhotoStatus::Processed)
        ->and($this->rekognition->lastCommand())->toBeNull();
});

test('the first ready photo puts the event on sale', function () {
    $this->rekognition->detects([])->detects([]);
    $photo = processedPhoto();
    $published = $photo->event->published_at;

    detectBibs($photo);

    expect($photo->event->refresh()->status)->toBe(EventStatus::Selling)
        ->and($photo->event->published_at?->equalTo($published))->toBeTrue();

    $next = Photo::factory()->uploadedBy(EventPhotographer::query()->where('event_id', $photo->event_id)->sole())->processed()->create();
    Media::disk()->put((string) $next->ocr_path, 'ocr-bytes');

    expect(detectBibs($next)->status)->toBe(PhotoStatus::Ready)
        ->and($photo->event->refresh()->status)->toBe(EventStatus::Selling);
});

test('a ready photo is queued to index its faces', function () {
    $this->rekognition->detects([]);

    $photo = detectBibs(processedPhoto());

    Queue::assertPushedOn('images', IndexFacesJob::class, fn (IndexFacesJob $job): bool => $job->photo->is($photo));
});

test('a photo that is not read is not queued to index its faces', function () {
    $this->rekognition->fails();

    rescue(fn () => DetectBibsJob::dispatchSync(processedPhoto()), report: false);

    Queue::assertNotPushed(IndexFacesJob::class);
});

test('a photo that is not read leaves the event as it was', function () {
    $this->rekognition->fails();
    $photo = processedPhoto();

    rescue(fn () => DetectBibsJob::dispatchSync($photo), report: false);

    expect($photo->event->refresh()->status)->toBe(EventStatus::Published);
});

test('the job runs on the images queue', function () {
    Queue::fake();

    DetectBibsJob::dispatch(processedPhoto());

    Queue::assertPushedOn('images', DetectBibsJob::class);
});
