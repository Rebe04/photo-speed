<?php

use App\Actions\Faces\DeleteEventFaceData;
use App\Actions\Faces\IdentifyBibsByFace;
use App\Actions\Sales\RecordSale;
use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\OrderItemType;
use App\Enums\PhotoStatus;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Jobs\IndexFacesJob;
use App\Jobs\ProcessPhotoJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Support\FaceCollection;
use App\Support\PackagePhotos;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeRekognition;

/**
 * Evento publicado con fin de ventas hace tantos días, y una inscripción
 * para subirle fotos.
 *
 * @param  array<string, mixed>  $rules
 */
function eventWithSalesEnded(?int $daysAgo, array $rules = []): EventPhotographer
{
    $event = Event::factory()->published([
        'sales_end_at' => $daysAgo === null ? null : now()->subDays($daysAgo),
        ...$rules,
    ])->create();

    return EventPhotographer::factory()->for($event)->create();
}

/**
 * Una foto lista del evento con la cara de la persona y, si se leyó, el
 * número debajo.
 */
function faceOfPersonIn(EventPhotographer $enrollment, FacePerson $person, ?string $bib = null): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $face = FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib, 'face_detection_id' => $face->id]);
    }

    return $face;
}

function deleteFaceData(Event $event): void
{
    app(DeleteEventFaceData::class)->handle($event);
}

beforeEach(function () {
    $this->rekognition = FakeRekognition::bind();
});

test('it deletes the collection and the faces of the event and keeps the people and every bib', function () {
    $enrollment = eventWithSalesEnded(90);
    $event = $enrollment->event;
    $person = FacePerson::factory()->for($event)->create();
    faceOfPersonIn($enrollment, $person, '1867');
    faceOfPersonIn($enrollment, $person, '1867');
    $unread = faceOfPersonIn($enrollment, $person);
    app(IdentifyBibsByFace::class)->handle($event);
    $other = FaceDetection::factory()->create();
    $this->rekognition->accepts();

    deleteFaceData($event);

    $given = $unread->photo->bibDetections()->sole();

    expect($this->rekognition->commandNames())->toBe(['DeleteCollection'])
        ->and($this->rekognition->command('DeleteCollection')['CollectionId'])->toBe(FaceCollection::id($event->id))
        ->and(FaceDetection::query()->pluck('id')->all())->toBe([$other->id])
        ->and($event->fresh()->faces_deleted_at)->not->toBeNull()
        ->and($event->fresh()->face_collection_deleted_at)->not->toBeNull()
        ->and($person->fresh()->bib_number)->toBe('1867')
        ->and(BibDetection::query()->count())->toBe(3)
        ->and(BibDetection::query()->whereNotNull('face_detection_id')->exists())->toBeFalse()
        ->and($given->bib_number)->toBe('1867')
        ->and($given->source)->toBe(BibDetectionSource::Face)
        ->and($given->status)->toBe(BibDetectionStatus::Confirmed);
});

test('before deleting the faces it copies the photos of each package by face to its right', function () {
    $enrollment = eventWithSalesEnded(90);
    $event = $enrollment->event;
    $person = FacePerson::factory()->for($event)->create();
    $faces = [faceOfPersonIn($enrollment, $person), faceOfPersonIn($enrollment, $person)];
    $someoneElse = faceOfPersonIn($enrollment, FacePerson::factory()->for($event)->create());
    $order = Order::factory()->for($event)->paid()->create();
    $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $person->id, 'price' => 45000]);
    app(RecordSale::class)->handle($order);
    $entitlement = $order->items()->sole()->entitlement;
    $this->rekognition->accepts();

    deleteFaceData($event);

    expect(FaceDetection::query()->exists())->toBeFalse()
        ->and($entitlement->photos()->pluck('photos.id')->all())->toEqualCanonicalizing(array_map(fn (FaceDetection $face): int => $face->photo_id, $faces))
        ->and(PackagePhotos::of($entitlement)->pluck('id')->all())->toEqualCanonicalizing(array_map(fn (FaceDetection $face): int => $face->photo_id, $faces))
        ->and($entitlement->photos()->whereKey($someoneElse->photo_id)->exists())->toBeFalse();
});

test('an event that never saved faces has no collection to delete', function () {
    $event = eventWithSalesEnded(90)->event;
    $this->rekognition->fails('ResourceNotFoundException');

    deleteFaceData($event);

    expect($event->fresh()->face_collection_deleted_at)->not->toBeNull();
});

test('when Rekognition fails to delete the collection it is tried again the next day', function () {
    $enrollment = eventWithSalesEnded(90);
    $event = $enrollment->event;
    faceOfPersonIn($enrollment, FacePerson::factory()->for($event)->create());
    $this->rekognition->fails();

    expect(fn () => deleteFaceData($event))->toThrow(RekognitionException::class)
        ->and(FaceDetection::query()->exists())->toBeFalse()
        ->and($event->fresh()->faces_deleted_at)->not->toBeNull()
        ->and($event->fresh()->face_collection_deleted_at)->toBeNull();

    $this->rekognition->accepts();
    $this->artisan('faces:delete-expired')->assertSuccessful();

    expect($this->rekognition->commandNames())->toBe(['DeleteCollection', 'DeleteCollection'])
        ->and($event->fresh()->face_collection_deleted_at)->not->toBeNull();
});

test('running it again is harmless and the command does not come back', function () {
    $enrollment = eventWithSalesEnded(90);
    faceOfPersonIn($enrollment, FacePerson::factory()->for($enrollment->event)->create(), '1867');
    $this->rekognition->accepts()->fails('ResourceNotFoundException');

    deleteFaceData($enrollment->event);
    deleteFaceData($enrollment->event);
    $this->artisan('faces:delete-expired')
        ->expectsOutputToContain('Se borraron los datos faciales de 0 eventos.')
        ->assertSuccessful();

    expect($this->rekognition->commandNames())->toBe(['DeleteCollection', 'DeleteCollection'])
        ->and(BibDetection::query()->sole()->bib_number)->toBe('1867');
});

test('the command deletes the face data of the events whose sales ended the days of the retention ago', function () {
    $expired = eventWithSalesEnded(90)->event;
    $recent = eventWithSalesEnded(89)->event;
    $selling = eventWithSalesEnded(null, ['upload_deadline' => now()->subDays(100)])->event;
    $selling->rules->forceFill(['sales_end_at' => now()->addDays(10)])->save();
    $this->rekognition->accepts();

    $this->artisan('faces:delete-expired')
        ->expectsOutputToContain('Se borraron los datos faciales de 1 eventos.')
        ->assertSuccessful();

    expect($this->rekognition->command('DeleteCollection')['CollectionId'])->toBe(FaceCollection::id($expired->id))
        ->and($expired->fresh()->faces_deleted_at)->not->toBeNull()
        ->and($recent->fresh()->faces_deleted_at)->toBeNull()
        ->and($selling->fresh()->faces_deleted_at)->toBeNull();
});

test('without an end of sales it counts from the close of the upload', function () {
    $expired = eventWithSalesEnded(null, ['upload_deadline' => now()->subDays(90)])->event;
    eventWithSalesEnded(null, ['upload_deadline' => now()->subDays(89)]);
    $this->rekognition->accepts();

    $this->artisan('faces:delete-expired')->assertSuccessful();

    expect($this->rekognition->commandNames())->toBe(['DeleteCollection'])
        ->and($expired->fresh()->faces_deleted_at)->not->toBeNull();
});

test('the days of the retention come from the config', function () {
    config(['photospeed.face_data_retention_days' => 30]);
    $expired = eventWithSalesEnded(30)->event;
    $this->rekognition->accepts();

    $this->artisan('faces:delete-expired')->assertSuccessful();

    expect($expired->fresh()->faces_deleted_at)->not->toBeNull();
});

test('it leaves alone the events already deleted, unless faces were left', function () {
    $deleted = ['faces_deleted_at' => now()->subDays(30), 'face_collection_deleted_at' => now()->subDays(30)];
    eventWithSalesEnded(120)->event->forceFill($deleted)->save();
    $leftover = eventWithSalesEnded(120);
    $leftover->event->forceFill($deleted)->save();
    faceOfPersonIn($leftover, FacePerson::factory()->for($leftover->event)->create());
    $this->rekognition->accepts();

    $this->artisan('faces:delete-expired')
        ->expectsOutputToContain('Se borraron los datos faciales de 1 eventos.')
        ->assertSuccessful();

    expect($this->rekognition->command('DeleteCollection')['CollectionId'])->toBe(FaceCollection::id($leftover->event->id))
        ->and(FaceDetection::query()->exists())->toBeFalse();
});

test('an event that fails does not stop the others', function () {
    $failing = eventWithSalesEnded(100)->event;
    $next = eventWithSalesEnded(95)->event;
    $this->rekognition->fails()->accepts();

    $this->artisan('faces:delete-expired')
        ->expectsOutputToContain('No se pudieron borrar los de 1 eventos.')
        ->assertFailed();

    expect($this->rekognition->command('DeleteCollection', 1)['CollectionId'])->toBe(FaceCollection::id($next->id))
        ->and($next->fresh()->face_collection_deleted_at)->not->toBeNull()
        ->and($failing->fresh()->face_collection_deleted_at)->toBeNull();
});

test('it runs every day on one server', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'faces:delete-expired'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 3 * * *')
        ->and($event->onOneServer)->toBeTrue();
});

describe('after the deletion', function () {
    beforeEach(function () {
        $this->enrollment = eventWithSalesEnded(90);
        $this->event = $this->enrollment->event;
        $this->event->forceFill(['faces_deleted_at' => now()])->save();
    });

    test('a ready photo does not save its faces', function () {
        $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();

        IndexFacesJob::dispatchSync($photo);

        expect($this->rekognition->commands)->toBe([])
            ->and($photo->fresh()->faces_indexed_at)->toBeNull();
    });

    test('the identification by face is not asked for', function () {
        Queue::fake();

        IdentifyBibsByFaceJob::request($this->event->id);

        Queue::assertNothingPushed();
        expect($this->event->fresh()->bibs_identification_requested_at)->toBeNull();
    });

    test('the identification by face does not undo the bibs the face gave', function () {
        $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
        BibDetection::factory()->for($photo)->create(['bib_number' => '1867', 'source' => BibDetectionSource::Face, 'confidence' => null]);

        expect(app(IdentifyBibsByFace::class)->handle($this->event))->toBeTrue()
            ->and($photo->bibDetections()->sole()->source)->toBe(BibDetectionSource::Face)
            ->and($this->event->fresh()->bibs_identified_at)->toBeNull();
    });

    test('the identification stops if the deletion starts while it reads the event', function () {
        $this->event->forceFill(['faces_deleted_at' => null])->save();
        $person = FacePerson::factory()->for($this->event)->create();
        faceOfPersonIn($this->enrollment, $person, '1867');
        faceOfPersonIn($this->enrollment, $person, '1867');
        $unread = faceOfPersonIn($this->enrollment, $person);
        app(IdentifyBibsByFace::class)->handle($this->event);

        // El borrado empieza justo después de leer los dorsales: el plan ve el evento sin caras.
        $started = false;
        DB::listen(function (QueryExecuted $query) use (&$started): void {
            if (! $started && str_contains($query->sql, 'from "bib_detections"')) {
                $started = true;
                $this->event->forceFill(['faces_deleted_at' => now()])->save();
                FaceDetection::query()->delete();
            }
        });

        expect(app(IdentifyBibsByFace::class)->handle($this->event))->toBeTrue()
            ->and($started)->toBeTrue()
            ->and($unread->photo->bibDetections()->sole()->source)->toBe(BibDetectionSource::Face);
    });

    test('the rescue does not queue its faces nor its identification', function () {
        Queue::fake();
        $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
        $photo->forceFill(['updated_at' => now()->subHour()])->saveQuietly();
        $this->event->forceFill(['bibs_identification_requested_at' => now()->subHour()])->save();
        $stuck = Photo::factory()->uploadedBy($this->enrollment)->processed()->create(['status' => PhotoStatus::Uploaded]);
        $stuck->forceFill(['updated_at' => now()->subHour()])->saveQuietly();

        $this->artisan('photos:requeue-stuck')->assertSuccessful();

        Queue::assertNotPushed(IndexFacesJob::class);
        Queue::assertNotPushed(IdentifyBibsByFaceJob::class);
        Queue::assertPushed(ProcessPhotoJob::class, 1);
    });
});
