<?php

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Jobs\RereadBibsJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeRekognition;

/**
 * Una foto lista del evento, con su versión para OCR, y sus lecturas del OCR
 * de antes de la 1.34 (sin el texto leído).
 *
 * @param  array<string, array<string, mixed>>  $bibs  dorsal => columnas
 * @param  array<string, mixed>  $attributes
 */
function readPhoto(EventPhotographer $enrollment, array $bibs, array $attributes = []): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['ocr_path' => 'ocr/'.uniqid().'.jpg', ...$attributes]);
    Media::disk()->put((string) $photo->ocr_path, 'ocr-bytes');

    foreach ($bibs as $bib => $columns) {
        BibDetection::factory()->for($photo)->create(['bib_number' => (string) $bib, 'source' => BibDetectionSource::Ocr, ...$columns]);
    }

    return $photo;
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->rekognition = FakeRekognition::bind();
    $this->event = Event::factory()->published(['bib_min' => 1, 'bib_max' => 999, 'bib_digits' => 3])->create(['slug' => 'carrera-de-la-mujer']);
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
});

test('the command queues only the photos with short readings nobody reviewed and without their text', function () {
    $short = readPhoto($this->enrollment, ['6' => []]);
    readPhoto($this->enrollment, ['202' => []]);
    readPhoto($this->enrollment, ['9' => ['detected_text' => '009']]);
    readPhoto($this->enrollment, ['7' => ['reviewed_by' => User::factory()->create()->id, 'status' => BibDetectionStatus::Confirmed]]);
    readPhoto($this->enrollment, ['8' => ['source' => BibDetectionSource::Manual]]);
    readPhoto($this->enrollment, ['5' => []], ['bibs_reviewed_at' => now()]);
    Queue::fake();

    $this->artisan('bibs:reread', ['event' => 'carrera-de-la-mujer', '--dry-run' => true])
        ->expectsOutputToContain('Hay 1 fotos para volver a leer')
        ->assertSuccessful();
    Queue::assertNothingPushed();

    $this->artisan('bibs:reread', ['event' => 'carrera-de-la-mujer'])->assertSuccessful();

    Queue::assertPushed(RereadBibsJob::class, 1);
    Queue::assertPushed(RereadBibsJob::class, fn (RereadBibsJob $job): bool => $job->photo->is($short));
});

test('the command refuses an event without zero padded bibs', function () {
    $this->event->rules->update(['bib_digits' => null]);

    $this->artisan('bibs:reread', ['event' => 'carrera-de-la-mujer'])
        ->expectsOutputToContain('no escribe sus dorsales con ceros')
        ->assertFailed();

    $this->artisan('bibs:reread', ['event' => 'otro'])->assertFailed();
});

test('rereading only fills the read text, without touching the status, the face or the reviewed readings', function () {
    $reviewer = User::factory()->create();
    $photo = readPhoto($this->enrollment, [
        '6' => ['status' => BibDetectionStatus::Confirmed, 'confidence' => 9300],
        '9' => ['status' => BibDetectionStatus::Confirmed, 'reviewed_by' => $reviewer->id],
        '42' => ['status' => BibDetectionStatus::Suggested],
    ]);
    $face = FaceDetection::factory()->for($photo)->create();
    $photo->bibDetections()->where('bib_number', '6')->update(['face_detection_id' => $face->id]);
    Queue::fake([IdentifyBibsByFaceJob::class]);
    // El «6» suelto y el «006» en la misma foto: manda el completo. El 42 ya no se lee.
    $this->rekognition->detects([
        FakeRekognition::word('6', 99.0),
        FakeRekognition::word('006', 85.0),
        FakeRekognition::word('9'),
        FakeRekognition::word('77'),
    ]);

    RereadBibsJob::dispatchSync($photo);

    $bibs = $photo->bibDetections()->get()->keyBy('bib_number');

    // No crea el 77 ni borra el 42.
    expect($bibs)->toHaveCount(3)
        ->and($bibs['6']->detected_text)->toBe('006')
        ->and($bibs['6']->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($bibs['6']->confidence)->toBe(9300)
        ->and($bibs['6']->face_detection_id)->toBe($face->id)
        ->and($bibs['9']->detected_text)->toBe('9')
        ->and($bibs['9']->reviewed_by)->toBe($reviewer->id)
        ->and($bibs['42']->detected_text)->toBeNull()
        ->and($bibs['42']->status)->toBe(BibDetectionStatus::Suggested);
    Queue::assertPushed(IdentifyBibsByFaceJob::class, 1);
});

test('after rereading the identification by face rejects the short reading nobody reviewed', function () {
    $photo = readPhoto($this->enrollment, ['6' => ['status' => BibDetectionStatus::Confirmed]]);
    $this->rekognition->detects([FakeRekognition::word('6')]);

    RereadBibsJob::dispatchSync($photo);

    expect($photo->bibDetections()->sole()->status)->toBe(BibDetectionStatus::Rejected);
});
