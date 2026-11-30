<?php

use App\Actions\Faces\AssignFacesToPeople;
use App\Enums\OrderItemType;
use App\Enums\PhotoStatus;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Jobs\IndexFacesJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Support\FaceCollection;
use App\Support\FaceRules;
use App\Support\Media;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Support\FakeRekognition;

/**
 * FaceId de Rekognition (un uuid) fácil de leer en los tests.
 */
function faceId(int $n): string
{
    return sprintf('00000000-0000-4000-8000-%012d', $n);
}

/**
 * Foto lista, con su versión para OCR en el disco, en el evento de esta
 * inscripción (o en uno nuevo).
 */
function readyPhoto(?EventPhotographer $enrollment = null): Photo
{
    $enrollment ??= EventPhotographer::factory()->for(Event::factory()->published())->create();
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    Media::disk()->put((string) $photo->ocr_path, 'ocr-bytes');

    return $photo;
}

function indexFaces(Photo $photo): Photo
{
    IndexFacesJob::dispatchSync($photo);

    return $photo->refresh();
}

function faceOf(string $faceId): FaceDetection
{
    return FaceDetection::query()->where('rekognition_face_id', $faceId)->sole();
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->rekognition = FakeRekognition::bind();
    $this->enrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
});

test('the faces of the OCR version are saved and the photo is marked as indexed', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([FakeRekognition::face(faceId(1), 87.654, ['left' => 0.3, 'top' => 0.1, 'width' => 0.05, 'height' => 0.08])])
        ->finds();

    $photo = indexFaces($photo);
    $face = $photo->faceDetections()->sole();

    expect($photo->faces_indexed_at)->not->toBeNull()
        ->and($photo->status)->toBe(PhotoStatus::Ready)
        ->and($face->rekognition_face_id)->toBe(faceId(1))
        ->and($face->bbox)->toEqual(['left' => 0.3, 'top' => 0.1, 'width' => 0.05, 'height' => 0.08])
        ->and($face->sharpness)->toBe(8765)
        ->and($face->width_px)->toBe(96);
});

test('it sends the OCR version to the collection of the event, without the quality filter', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->indexes([]);

    indexFaces($photo);
    $command = $this->rekognition->command('IndexFaces');

    expect($command['CollectionId'])->toBe(FaceCollection::id($photo->event_id))
        ->and($command['Image'])->toBe(['Bytes' => 'ocr-bytes'])
        ->and($command['ExternalImageId'])->toBe((string) $photo->id)
        ->and($command['QualityFilter'])->toBe('NONE');
});

test('the collection of an event carries the environment', function () {
    config(['services.rekognition.collection_id' => 'photo-speed']);

    expect(FaceCollection::id(42))->toBe('photo-speed-testing-event-42');
});

test('a photo without faces is marked as indexed without searching', function () {
    $this->rekognition->indexes([]);

    $photo = indexFaces(readyPhoto($this->enrollment));

    expect($photo->faces_indexed_at)->not->toBeNull()
        ->and($this->rekognition->commandNames())->toBe(['IndexFaces']);
});

test('faces narrower than 30 px are deleted from the collection and not saved', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([
            FakeRekognition::face(faceId(1), box: ['width' => 0.0156]),
            FakeRekognition::face(faceId(2), box: ['width' => 0.015]),
        ])
        ->accepts()
        ->finds();

    indexFaces($photo);

    expect($photo->faceDetections()->pluck('rekognition_face_id')->all())->toBe([faceId(1)])
        ->and(faceOf(faceId(1))->width_px)->toBe(FaceRules::MIN_WIDTH_PX)
        ->and($this->rekognition->command('DeleteFaces')['FaceIds'])->toBe([faceId(2)]);
});

test('the face size is measured on the OCR version of photos of any size', function () {
    $enrollment = $this->enrollment;
    $small = Photo::factory()->uploadedBy($enrollment)->ready()->create(['width' => 800, 'height' => 1200]);
    Media::disk()->put((string) $small->ocr_path, 'ocr-bytes');
    // Una foto más pequeña que la versión para OCR no se agranda: 0,05 de 800 px son 40 px.
    $this->rekognition->indexes([FakeRekognition::face(faceId(1))])->finds();

    indexFaces($small);

    expect(faceOf(faceId(1))->width_px)->toBe(40);
});

test('the first photo of an event creates its collection', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->fails('ResourceNotFoundException')
        ->accepts()
        ->indexes([]);

    $photo = indexFaces($photo);

    expect($this->rekognition->commandNames())->toBe(['IndexFaces', 'CreateCollection', 'IndexFaces'])
        ->and($this->rekognition->command('CreateCollection')['CollectionId'])->toBe(FaceCollection::id($photo->event_id))
        ->and($photo->faces_indexed_at)->not->toBeNull();
});

test('a sharp face that looks like no one becomes a new person of the event', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->indexes([FakeRekognition::face(faceId(1))])->finds();

    indexFaces($photo);
    $person = faceOf(faceId(1))->person;

    expect($person)->not->toBeNull()
        ->and($person?->event_id)->toBe($photo->event_id)
        ->and($person?->bib_number)->toBeNull();
});

test('it searches each face in the collection from 95% of similarity', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->indexes([FakeRekognition::face(faceId(1))])->finds();

    indexFaces($photo);
    $command = $this->rekognition->command('SearchFaces');

    expect($command['CollectionId'])->toBe(FaceCollection::id($photo->event_id))
        ->and($command['FaceId'])->toBe(faceId(1))
        ->and($command['FaceMatchThreshold'])->toBe(95);
});

test('a face joins the person of the most similar face already saved', function () {
    $first = FacePerson::factory()->for($this->enrollment->event)->create();
    $second = FacePerson::factory()->for($this->enrollment->event)->create();
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($first, 'person')->create(['rekognition_face_id' => faceId(1)]);
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($second, 'person')->create(['rekognition_face_id' => faceId(2)]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(3))])->finds([faceId(1) => 96.1, faceId(2) => 99.2]);

    indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(3))->face_person_id)->toBe($second->id)
        ->and(FacePerson::query()->count())->toBe(2);
});

test('a sharp face prefers the person of a sharp face over the one of a more similar blurry face', function () {
    // La borrosa se parece a dos corredores: no puede hacer de puente.
    $blurry = FacePerson::factory()->for($this->enrollment->event)->create();
    $sharp = FacePerson::factory()->for($this->enrollment->event)->create();
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($blurry, 'person')->create(['rekognition_face_id' => faceId(1), 'sharpness' => 100]);
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($sharp, 'person')->create(['rekognition_face_id' => faceId(2)]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(3))])->finds([faceId(1) => 99.5, faceId(2) => 96.0]);

    indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(3))->face_person_id)->toBe($sharp->id);
});

test('two photos of the same person indexed at once end up in one person', function () {
    // A y B se registran a la vez: B guardó su cara antes de que A la buscara,
    // y B buscó antes de que A existiera, así que solo A la ve.
    $photoA = readyPhoto($this->enrollment);
    $photoB = readyPhoto($this->enrollment);
    FaceDetection::factory()->for($photoB)->create(['rekognition_face_id' => faceId(2)]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(1))])->finds([faceId(2) => 99.0]);

    indexFaces($photoA);
    app(AssignFacesToPeople::class)->handle($photoB, [faceId(2) => []]);

    expect(faceOf(faceId(1))->face_person_id)->not->toBeNull()
        ->and(faceOf(faceId(2))->face_person_id)->toBe(faceOf(faceId(1))->face_person_id)
        ->and(FacePerson::query()->count())->toBe(1)
        ->and($photoB->refresh()->faces_indexed_at)->not->toBeNull();
});

test('a blurry face joins the person of a sharp face that looks like it', function () {
    $person = FacePerson::factory()->for($this->enrollment->event)->create();
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($person, 'person')->create(['rekognition_face_id' => faceId(1)]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(2), sharpness: 5.0)])->finds([faceId(1) => 97.0]);

    indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(2))->face_person_id)->toBe($person->id);
});

test('two blurry faces are never joined', function () {
    $person = FacePerson::factory()->for($this->enrollment->event)->create();
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($person, 'person')->create(['rekognition_face_id' => faceId(1), 'sharpness' => 500]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(2), sharpness: 5.0)])->finds([faceId(1) => 99.0]);

    indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(2))->face_person_id)->toBeNull()
        ->and(FacePerson::query()->count())->toBe(1);
});

test('a face is sharp from a Rekognition sharpness of 30', function (float $sharpness, bool $sharp) {
    $this->rekognition->indexes([FakeRekognition::face(faceId(1), $sharpness)])->finds();

    indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(1))->face_person_id !== null)->toBe($sharp);
})->with([
    'the level below 30' => [26.0, false],
    'exactly 30' => [30.0, true],
    'the level above 30' => [32.0, true],
]);

test('a blurry face that looks like no one waits without a person', function () {
    $this->rekognition->indexes([FakeRekognition::face(faceId(1), sharpness: 5.0)])->finds();

    $photo = indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(1))->face_person_id)->toBeNull()
        ->and($photo->faces_indexed_at)->not->toBeNull()
        ->and(FacePerson::query()->count())->toBe(0);
});

test('a sharp face brings in the blurry faces that were waiting', function () {
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->create(['rekognition_face_id' => faceId(1), 'sharpness' => 500]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(2))])->finds([faceId(1) => 98.0]);

    indexFaces(readyPhoto($this->enrollment));
    $person = faceOf(faceId(2))->face_person_id;

    expect($person)->not->toBeNull()
        ->and(faceOf(faceId(1))->face_person_id)->toBe($person);
});

test('a blurry face and a sharp face without a person yet start one together', function () {
    // La nítida se registró a la vez, en otro worker, y todavía no tiene persona.
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->create(['rekognition_face_id' => faceId(1)]);
    $this->rekognition->indexes([FakeRekognition::face(faceId(2), sharpness: 5.0)])->finds([faceId(1) => 98.0]);

    indexFaces(readyPhoto($this->enrollment));
    $person = faceOf(faceId(2))->face_person_id;

    expect($person)->not->toBeNull()
        ->and(faceOf(faceId(1))->face_person_id)->toBe($person)
        ->and(FacePerson::query()->count())->toBe(1);
});

test('a face found by Rekognition but not saved by us is ignored', function () {
    $this->rekognition->indexes([FakeRekognition::face(faceId(1), sharpness: 5.0)])->finds([faceId(9) => 99.0]);

    indexFaces(readyPhoto($this->enrollment));

    expect(faceOf(faceId(1))->face_person_id)->toBeNull();
});

test('two people in the same photo are two people', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([
            FakeRekognition::face(faceId(1), box: ['left' => 0.2]),
            FakeRekognition::face(faceId(2), box: ['left' => 0.7]),
        ])
        ->finds()
        ->finds();

    indexFaces($photo);

    expect(faceOf(faceId(1))->face_person_id)->not->toBeNull()
        ->and(faceOf(faceId(1))->face_person_id)->not->toBe(faceOf(faceId(2))->face_person_id);
});

test('each bib read goes to the face above it', function () {
    $photo = readyPhoto($this->enrollment);
    // Dos corredores: cara a 0,20 y a 0,70 del ancho; cada dorsal en el pecho de uno.
    $left = BibDetection::factory()->for($photo)->create(['bib_number' => '101', 'bbox' => ['left' => 0.19, 'top' => 0.45, 'width' => 0.08, 'height' => 0.05]]);
    $right = BibDetection::factory()->for($photo)->create(['bib_number' => '202', 'bbox' => ['left' => 0.68, 'top' => 0.5, 'width' => 0.08, 'height' => 0.05]]);
    // El «10K» de un pendón, lejos de las dos caras.
    $banner = BibDetection::factory()->for($photo)->create(['bib_number' => '10', 'bbox' => ['left' => 0.45, 'top' => 0.02, 'width' => 0.05, 'height' => 0.03]]);
    $manual = BibDetection::factory()->for($photo)->manual()->create(['bib_number' => '303']);
    $this->rekognition
        ->indexes([
            FakeRekognition::face(faceId(1), box: ['left' => 0.2, 'top' => 0.2]),
            FakeRekognition::face(faceId(2), box: ['left' => 0.7, 'top' => 0.22]),
        ])
        ->finds()
        ->finds();

    indexFaces($photo);

    expect($left->refresh()->face_detection_id)->toBe(faceOf(faceId(1))->id)
        ->and($right->refresh()->face_detection_id)->toBe(faceOf(faceId(2))->id)
        ->and($banner->refresh()->face_detection_id)->toBeNull()
        ->and($manual->refresh()->face_detection_id)->toBeNull();
});

test('a failed attempt deletes from the collection every face it registered', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([
            FakeRekognition::face(faceId(1)),
            FakeRekognition::face(faceId(2), box: ['width' => 0.01]),
        ])
        // Falla el borrado de la cara diminuta, antes de guardar nada.
        ->fails()
        ->accepts();

    expect(fn () => IndexFacesJob::dispatchSync($photo))->toThrow(RekognitionException::class);

    expect($this->rekognition->command('DeleteFaces', 1)['FaceIds'])->toBe([faceId(1), faceId(2)])
        ->and($photo->faceDetections()->count())->toBe(0)
        ->and($photo->refresh()->faces_indexed_at)->toBeNull();
});

test('a retry deletes the faces saved by an attempt that could not clean up', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([FakeRekognition::face(faceId(1))])
        ->fails()
        // Tampoco responde al borrar: la fila queda para el siguiente intento.
        ->fails();

    expect(fn () => IndexFacesJob::dispatchSync($photo))->toThrow(RekognitionException::class);
    expect($photo->refresh()->faces_indexed_at)->toBeNull()
        ->and($photo->faceDetections()->count())->toBe(1);

    $this->rekognition
        ->accepts()
        ->indexes([FakeRekognition::face(faceId(2))])
        ->finds();

    indexFaces($photo);

    expect($this->rekognition->command('DeleteFaces', 1)['FaceIds'])->toBe([faceId(1)])
        ->and($photo->faceDetections()->pluck('rekognition_face_id')->all())->toBe([faceId(2)])
        ->and($photo->faces_indexed_at)->not->toBeNull();
});

test('a person left without faces by a retry is deleted', function () {
    $photo = readyPhoto($this->enrollment);
    $alone = FacePerson::factory()->for($this->enrollment->event)->create();
    $shared = FacePerson::factory()->for($this->enrollment->event)->create();
    FaceDetection::factory()->for($photo)->for($alone, 'person')->create(['rekognition_face_id' => faceId(1)]);
    FaceDetection::factory()->for($photo)->for($shared, 'person')->create(['rekognition_face_id' => faceId(2)]);
    FaceDetection::factory()->for(readyPhoto($this->enrollment))->for($shared, 'person')->create(['rekognition_face_id' => faceId(3)]);
    $this->rekognition->accepts()->indexes([]);

    indexFaces($photo);

    expect(FacePerson::query()->pluck('id')->all())->toBe([$shared->id]);
});

test('a person with a face package is kept even without faces', function () {
    $photo = readyPhoto($this->enrollment);
    $bought = FacePerson::factory()->for($this->enrollment->event)->create();
    FaceDetection::factory()->for($photo)->for($bought, 'person')->create(['rekognition_face_id' => faceId(1)]);
    $order = Order::factory()->create(['event_id' => $this->enrollment->event_id]);
    $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $bought->id, 'price' => 45000]);
    $this->rekognition->accepts()->indexes([]);

    indexFaces($photo);

    expect(FacePerson::query()->pluck('id')->all())->toBe([$bought->id]);
});

test('a photo that is not ready or already has its faces is left alone', function (string $state) {
    $photo = readyPhoto($this->enrollment);
    $photo->forceFill(match ($state) {
        'indexed' => ['faces_indexed_at' => now()],
        'hidden' => ['status' => PhotoStatus::Hidden],
        'processed' => ['status' => PhotoStatus::Processed],
    })->save();

    IndexFacesJob::dispatchSync($photo);

    expect($this->rekognition->commands)->toBe([]);
})->with(['indexed', 'hidden', 'processed']);

test('a face the collection does not show yet is searched again after a moment', function () {
    Sleep::fake();
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([FakeRekognition::face(faceId(1))])
        ->fails('InvalidParameterException', 'faceId was not found in the collection.')
        ->finds();

    indexFaces($photo);

    expect($photo->faces_indexed_at)->not->toBeNull()
        ->and($this->rekognition->commandNames())->toBe(['IndexFaces', 'SearchFaces', 'SearchFaces'])
        ->and($this->rekognition->command('SearchFaces', 1)['FaceId'])->toBe(faceId(1))
        ->and(faceOf(faceId(1))->face_person_id)->not->toBeNull();
    Sleep::assertSequence([Sleep::usleep(1_000_000)]);
});

test('a face that takes several seconds to show up is still found', function () {
    Sleep::fake();
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([FakeRekognition::face(faceId(1))])
        ->fails('InvalidParameterException', 'faceId was not found in the collection.')
        ->fails('InvalidParameterException', 'faceId was not found in the collection.')
        ->fails('InvalidParameterException', 'faceId was not found in the collection.')
        ->finds();

    indexFaces($photo);

    expect($photo->faces_indexed_at)->not->toBeNull()
        ->and(faceOf(faceId(1))->face_person_id)->not->toBeNull();
    Sleep::assertSequence([Sleep::usleep(1_000_000), Sleep::usleep(2_000_000), Sleep::usleep(4_000_000)]);
});

test('a face still missing after five searches fails the attempt and cleans up', function () {
    Sleep::fake();
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->indexes([FakeRekognition::face(faceId(1))]);

    foreach (range(1, 5) as $search) {
        $this->rekognition->fails('InvalidParameterException', 'faceId was not found in the collection.');
    }

    $this->rekognition->accepts();

    expect(fn () => IndexFacesJob::dispatchSync($photo))->toThrow(RekognitionException::class);

    expect($this->rekognition->commandNames())->toBe(['IndexFaces', ...array_fill(0, 5, 'SearchFaces'), 'DeleteFaces'])
        ->and($this->rekognition->command('DeleteFaces')['FaceIds'])->toBe([faceId(1)])
        ->and($photo->faceDetections()->count())->toBe(0)
        ->and($photo->refresh()->faces_indexed_at)->toBeNull();
    Sleep::assertSequence([Sleep::usleep(1_000_000), Sleep::usleep(2_000_000), Sleep::usleep(4_000_000), Sleep::usleep(8_000_000)]);
});

test('the faces of a photo share one wait budget so the attempt ends before its timeout', function () {
    Sleep::fake();
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->indexes([FakeRekognition::face(faceId(1)), FakeRekognition::face(faceId(2))]);

    // La primera aparece en la quinta búsqueda, tras 15 s de espera.
    foreach (range(1, 4) as $search) {
        $this->rekognition->fails('InvalidParameterException', 'faceId was not found in the collection.');
    }

    $this->rekognition->finds();

    // A la segunda solo le quedan 5 s: espera 1 y 2, y la de 4 ya no cabe.
    foreach (range(1, 3) as $search) {
        $this->rekognition->fails('InvalidParameterException', 'faceId was not found in the collection.');
    }

    $this->rekognition->accepts();

    expect(fn () => IndexFacesJob::dispatchSync($photo))->toThrow(RekognitionException::class);

    expect($this->rekognition->commandNames())->toBe(['IndexFaces', ...array_fill(0, 8, 'SearchFaces'), 'DeleteFaces'])
        ->and($photo->refresh()->faces_indexed_at)->toBeNull();
    Sleep::assertSequence([
        Sleep::usleep(1_000_000), Sleep::usleep(2_000_000), Sleep::usleep(4_000_000), Sleep::usleep(8_000_000),
        Sleep::usleep(1_000_000), Sleep::usleep(2_000_000),
    ]);
});

test('other errors of the search are not searched again', function () {
    Sleep::fake();
    $photo = readyPhoto($this->enrollment);
    $this->rekognition
        ->indexes([FakeRekognition::face(faceId(1))])
        ->fails('InvalidParameterException', 'Request has invalid parameters')
        ->accepts();

    expect(fn () => IndexFacesJob::dispatchSync($photo))->toThrow(RekognitionException::class);

    expect($this->rekognition->commandNames())->toBe(['IndexFaces', 'SearchFaces', 'DeleteFaces']);
    Sleep::assertNeverSlept();
});

test('when Rekognition does not answer the photo keeps waiting for its faces', function () {
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->fails();

    expect(fn () => IndexFacesJob::dispatchSync($photo))->toThrow(RekognitionException::class);

    expect($photo->refresh()->faces_indexed_at)->toBeNull()
        ->and($photo->status)->toBe(PhotoStatus::Ready);
});

test('after its faces it asks for the identification by face of the event', function () {
    Queue::fake([IdentifyBibsByFaceJob::class]);
    $photo = readyPhoto($this->enrollment);
    $this->rekognition->indexes([])->finds();

    indexFaces($photo);

    Queue::assertPushed(IdentifyBibsByFaceJob::class, fn (IdentifyBibsByFaceJob $job): bool => $job->event->id === $photo->event_id);
});
