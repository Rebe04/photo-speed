<?php

use App\Actions\Bibs\RejectBibDetection;
use App\Actions\Faces\IdentifyBibsByFace;
use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * La cara de la persona en una foto nueva del evento y, si se leyó, el
 * número debajo.
 *
 * @param  array<string, mixed>  $reading
 */
function personInPhoto(EventPhotographer $enrollment, FacePerson $person, ?string $bib = null, array $reading = []): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $face = FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib, 'face_detection_id' => $face->id, ...$reading]);
    }

    return $face;
}

function identifyByFace(Event $event): void
{
    app(IdentifyBibsByFace::class)->handle($event);
}

beforeEach(function () {
    $this->enrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
    $this->event = $this->enrollment->event;
    $this->person = FacePerson::factory()->for($this->event)->create();
});

test('it corrects the readings and gives the bib of the person to the photos where the face shows', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $piece = personInPhoto($this->enrollment, $this->person, '867', ['bbox' => ['left' => 0.3, 'top' => 0.6, 'width' => 0.08, 'height' => 0.05]]);
    $unread = personInPhoto($this->enrollment, $this->person);

    identifyByFace($this->event);

    $wrong = $piece->photo->bibDetections()->where('bib_number', '867')->sole();
    $right = $piece->photo->bibDetections()->where('bib_number', '1867')->sole();
    $given = $unread->photo->bibDetections()->sole();

    expect($wrong->status)->toBe(BibDetectionStatus::Rejected)
        ->and($wrong->reviewed_by)->toBeNull()
        ->and($right->source)->toBe(BibDetectionSource::Face)
        ->and($right->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($right->bbox)->toEqual(['left' => 0.3, 'top' => 0.6, 'width' => 0.08, 'height' => 0.05])
        ->and($right->face_detection_id)->toBe($piece->id)
        ->and($right->confidence)->toBeNull()
        ->and($given->bib_number)->toBe('1867')
        ->and($given->source)->toBe(BibDetectionSource::Face)
        ->and($given->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($given->face_detection_id)->toBe($unread->id)
        ->and($this->person->fresh()->bib_number)->toBe('1867')
        ->and($this->event->fresh()->bibs_identified_at)->not->toBeNull();
});

test('running it again changes nothing', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '867');
    personInPhoto($this->enrollment, $this->person);

    identifyByFace($this->event);
    $before = BibDetection::query()->orderBy('id')->get()->map->only(['id', 'bib_number', 'status', 'source', 'updated_at'])->all();
    $this->travel(5)->minutes();

    identifyByFace($this->event);

    expect(BibDetection::query()->orderBy('id')->get()->map->only(['id', 'bib_number', 'status', 'source', 'updated_at'])->all())->toEqual($before);
});

test('what the face did is undone when the evidence goes away', function () {
    $first = personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $piece = personInPhoto($this->enrollment, $this->person, '867');
    $unread = personInPhoto($this->enrollment, $this->person);
    identifyByFace($this->event);

    // El organizador descarta una de las dos lecturas: el 1867 ya no es firme.
    $reviewer = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);
    app(RejectBibDetection::class)->handle($first->photo, $first->photo->bibDetections()->sole(), $reviewer);

    expect($piece->photo->bibDetections()->where('bib_number', '867')->sole()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($piece->photo->bibDetections()->where('bib_number', '1867')->sole()->status)->toBe(BibDetectionStatus::Suggested)
        ->and($unread->photo->bibDetections()->sole()->status)->toBe(BibDetectionStatus::Suggested)
        ->and($this->person->fresh()->bib_number)->toBeNull();
});

test('a bib the face gave is removed when the person no longer shows in the photo', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $unread = personInPhoto($this->enrollment, $this->person);
    identifyByFace($this->event);

    $unread->forceFill(['face_person_id' => null])->save();
    identifyByFace($this->event);

    expect($unread->photo->bibDetections()->exists())->toBeFalse();
});

test('what a reviewer decided and the photos without a visible bib are not touched', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $reviewed = personInPhoto($this->enrollment, $this->person, '867', ['reviewed_by' => User::factory()->create()->id, 'reviewed_at' => now()]);
    $withoutBib = personInPhoto($this->enrollment, $this->person);
    $withoutBib->photo->forceFill(['bibs_reviewed_at' => now(), 'bibs_reviewed_by' => User::factory()->create()->id])->save();

    identifyByFace($this->event);

    expect($reviewed->photo->bibDetections()->sole()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($withoutBib->photo->bibDetections()->exists())->toBeFalse();
});

test('only ready photos of the event are used', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    $hidden = personInPhoto($this->enrollment, $this->person, '1867');
    $hidden->photo->forceFill(['status' => PhotoStatus::Hidden])->save();
    $unread = personInPhoto($this->enrollment, $this->person);

    $other = EventPhotographer::factory()->for(Event::factory()->published())->create();
    personInPhoto($other, FacePerson::factory()->for($other->event)->create(), '1867');

    identifyByFace($this->event);

    expect($unread->photo->bibDetections()->sole()->status)->toBe(BibDetectionStatus::Suggested);
});

test('asking for it saves when and queues one job for the event, a little later', function () {
    Queue::fake();

    IdentifyBibsByFaceJob::request($this->event->id);

    expect($this->event->fresh()->bibs_identification_requested_at)->not->toBeNull();
    Queue::assertPushedOn('images', IdentifyBibsByFaceJob::class, fn (IdentifyBibsByFaceJob $job): bool => $job->event->is($this->event)
        && $job->delay === IdentifyBibsByFaceJob::DELAY_SECONDS
        && $job->uniqueId() === (string) $this->event->id);
});

test('the job runs the identification of its event', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $unread = personInPhoto($this->enrollment, $this->person);

    IdentifyBibsByFaceJob::dispatchSync($this->event);

    expect($unread->photo->bibDetections()->sole()->bib_number)->toBe('1867');
});

test('a reviewer decision on a photo with faces asks for the identification', function () {
    Queue::fake();
    $face = personInPhoto($this->enrollment, $this->person, '1867');
    $reviewer = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);

    app(RejectBibDetection::class)->handle($face->photo, $face->photo->bibDetections()->sole(), $reviewer);

    Queue::assertPushed(IdentifyBibsByFaceJob::class, 1);
});

test('a reviewer decision on a photo without faces does not', function () {
    Queue::fake();
    $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    $reading = BibDetection::factory()->for($photo)->create();
    $reviewer = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);

    app(RejectBibDetection::class)->handle($photo, $reading, $reviewer);

    Queue::assertNotPushed(IdentifyBibsByFaceJob::class);
});

test('a bib the face gave and a reviewer rejected is not given again', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $unread = personInPhoto($this->enrollment, $this->person);
    identifyByFace($this->event);

    $reviewer = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);
    app(RejectBibDetection::class)->handle($unread->photo, $unread->photo->bibDetections()->sole(), $reviewer);
    identifyByFace($this->event);

    $given = $unread->photo->bibDetections()->sole();

    expect($given->status)->toBe(BibDetectionStatus::Rejected)
        ->and($given->reviewed_by)->toBe($reviewer->id);
});

test('without time left it stops writing and is not marked as done', function () {
    personInPhoto($this->enrollment, $this->person, '1867');
    personInPhoto($this->enrollment, $this->person, '1867');
    $unread = personInPhoto($this->enrollment, $this->person);

    $finished = app(IdentifyBibsByFace::class)->handle($this->event, writeSeconds: -1);

    expect($finished)->toBeFalse()
        ->and($unread->photo->bibDetections()->exists())->toBeFalse()
        ->and($this->event->fresh()->bibs_identified_at)->toBeNull();
});

test('a job that did not finish asks for another round', function () {
    Queue::fake();
    $this->mock(IdentifyBibsByFace::class, fn ($mock) => $mock->shouldReceive('handle')->once()->andReturn(false));

    (new IdentifyBibsByFaceJob($this->event))->handle(app(IdentifyBibsByFace::class));

    Queue::assertPushed(IdentifyBibsByFaceJob::class, 1);
});
