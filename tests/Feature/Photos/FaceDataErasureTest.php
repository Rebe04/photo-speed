<?php

use App\Actions\Faces\EraseFaceData;
use App\Actions\Faces\IdentifyBibsByFace;
use App\Actions\Sales\RecordSale;
use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\FaceConsentPurpose;
use App\Enums\OrderItemType;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceConsent;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\FaceCollection;
use App\Support\PackagePhotos;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeRekognition;

/** Un evento publicado y una inscripción para subirle fotos. */
function erasureEnrollment(): EventPhotographer
{
    return EventPhotographer::factory()->for(Event::factory()->published())->create();
}

/**
 * Una foto lista del evento con la cara de la persona y, si se leyó, el
 * número debajo.
 */
function erasureFace(EventPhotographer $enrollment, ?FacePerson $person, ?string $bib = null): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $face = FaceDetection::factory()->for($photo)->create(['face_person_id' => $person?->id]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib, 'face_detection_id' => $face->id]);
    }

    return $face;
}

function selfie(int $width = 800, int $height = 1000): UploadedFile
{
    return UploadedFile::fake()->image('selfie.jpg', $width, $height);
}

beforeEach(function () {
    $this->rekognition = FakeRekognition::bind();
});

test('anyone can open the page', function () {
    $this->get(route('face-data-erasure.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('public/face-data-erasure'));
});

test('it erases every face of the person in each event and keeps their bibs', function () {
    $enrollment = erasureEnrollment();
    $event = $enrollment->event;
    $person = FacePerson::factory()->for($event)->create();
    $read = erasureFace($enrollment, $person, '1867');
    $readAgain = erasureFace($enrollment, $person, '1867');
    $unread = erasureFace($enrollment, $person);
    $blurry = erasureFace($enrollment, null);
    $someoneElse = erasureFace($enrollment, FacePerson::factory()->for($event)->create(), '42');
    app(IdentifyBibsByFace::class)->handle($event);

    $otherEnrollment = erasureEnrollment();
    $notThere = erasureFace($otherEnrollment, FacePerson::factory()->for($otherEnrollment->event)->create());
    // Una cara que Rekognition tiene y nosotros no: un intento de IndexFacesJob que se cayó.
    $lost = (string) Str::uuid();

    $matches = [$read->rekognition_face_id => 99.1, $blurry->rekognition_face_id => 96.0, $lost => 97.0];
    // Busca en los dos eventos a la vez y de nuevo, ya con el candado, donde la encontró.
    $this->rekognition->finds($matches)->finds()->finds($matches)->accepts();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])
        ->assertRedirect(route('face-data-erasure.show'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('faceDataErased', true);

    $search = $this->rekognition->command('SearchFacesByImage');
    $deleted = $this->rekognition->command('DeleteFaces');
    $given = $unread->photo->bibDetections()->sole();

    expect($this->rekognition->commandNames())->toBe(['SearchFacesByImage', 'SearchFacesByImage', 'SearchFacesByImage', 'DeleteFaces'])
        ->and($search['CollectionId'])->toBe(FaceCollection::id($event->id))
        ->and($search['FaceMatchThreshold'])->toBe(95)
        ->and($this->rekognition->command('SearchFacesByImage', 1)['CollectionId'])->toBe(FaceCollection::id($otherEnrollment->event_id))
        ->and($this->rekognition->command('SearchFacesByImage', 2)['CollectionId'])->toBe(FaceCollection::id($event->id))
        ->and($deleted['CollectionId'])->toBe(FaceCollection::id($event->id))
        ->and($deleted['FaceIds'])->toEqualCanonicalizing([
            $read->rekognition_face_id, $readAgain->rekognition_face_id, $unread->rekognition_face_id,
            $blurry->rekognition_face_id, $lost,
        ])
        ->and(FaceDetection::query()->pluck('id')->all())->toEqualCanonicalizing([$someoneElse->id, $notThere->id])
        ->and($person->fresh()->faces_erased_at)->not->toBeNull()
        ->and($person->fresh()->bib_number)->toBe('1867')
        ->and(BibDetection::query()->count())->toBe(4)
        ->and($given->source)->toBe(BibDetectionSource::Face)
        ->and($given->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($given->face_erased_at)->not->toBeNull()
        ->and($read->photo->bibDetections()->sole()->face_erased_at)->not->toBeNull()
        ->and($someoneElse->photo->bibDetections()->sole()->face_detection_id)->toBe($someoneElse->id)
        ->and($someoneElse->photo->bibDetections()->sole()->face_erased_at)->toBeNull();
});

test('the photos of a package by face of the person are kept for its buyer', function () {
    $enrollment = erasureEnrollment();
    $event = $enrollment->event;
    $person = FacePerson::factory()->for($event)->create();
    $faces = [erasureFace($enrollment, $person), erasureFace($enrollment, $person)];
    $someoneElse = FacePerson::factory()->for($event)->create();
    erasureFace($enrollment, $someoneElse);
    $orders = collect([$person, $someoneElse])->map(function (FacePerson $bought) use ($event): Order {
        $order = Order::factory()->for($event)->paid()->create();
        $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $bought->id, 'price' => 45000]);
        app(RecordSale::class)->handle($order);

        return $order;
    });
    $matches = [$faces[0]->rekognition_face_id => 99.1];
    $this->rekognition->finds($matches)->finds($matches)->accepts();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])->assertSessionHasNoErrors();

    $entitlement = $orders[0]->items()->sole()->entitlement;

    expect($person->faceDetections()->exists())->toBeFalse()
        ->and(PackagePhotos::of($entitlement)->pluck('id')->all())->toEqualCanonicalizing(array_map(fn (FaceDetection $face): int => $face->photo_id, $faces))
        ->and($orders[1]->items()->sole()->entitlement->photos()->exists())->toBeFalse();
});

test('the identification by face keeps everything it decided with the erased faces', function () {
    $enrollment = erasureEnrollment();
    $event = $enrollment->event;
    $person = FacePerson::factory()->for($event)->create();
    $read = erasureFace($enrollment, $person, '1867');
    erasureFace($enrollment, $person, '1867');
    $unread = erasureFace($enrollment, $person);
    // Un pedazo del dorsal bajo su cara, una lectura dudosa bajo su cara y otra lejos de ella.
    $piece = erasureFace($enrollment, $person);
    $pieceRow = BibDetection::factory()->for($piece->photo)->create(['bib_number' => '867', 'face_detection_id' => $piece->id]);
    $doubtful = erasureFace($enrollment, $person);
    $doubtfulRow = BibDetection::factory()->suggested()->for($doubtful->photo)->create(['bib_number' => '1867', 'face_detection_id' => $doubtful->id]);
    $far = erasureFace($enrollment, $person);
    $farRow = BibDetection::factory()->suggested()->for($far->photo)->create(['bib_number' => '1867', 'face_detection_id' => null, 'bbox' => ['left' => 0.0, 'top' => 0.9, 'width' => 0.05, 'height' => 0.05]]);
    app(IdentifyBibsByFace::class)->handle($event);

    expect($pieceRow->fresh()->status)->toBe(BibDetectionStatus::Rejected)
        ->and($doubtfulRow->fresh()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($farRow->fresh()->status)->toBe(BibDetectionStatus::Confirmed);

    $this->rekognition->finds([$read->rekognition_face_id => 99.1])->finds([$read->rekognition_face_id => 99.1])->accepts();
    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])->assertSessionHasNoErrors();
    $before = BibDetection::query()->orderBy('id')->get(['id', 'bib_number', 'source', 'status'])->toArray();

    expect(app(IdentifyBibsByFace::class)->handle($event))->toBeTrue()
        ->and(BibDetection::query()->orderBy('id')->get(['id', 'bib_number', 'source', 'status'])->toArray())->toBe($before)
        ->and($unread->photo->bibDetections()->sole()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($pieceRow->fresh()->status)->toBe(BibDetectionStatus::Rejected)
        ->and($doubtfulRow->fresh()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($farRow->fresh()->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($person->fresh()->bib_number)->toBe('1867');
});

test('an identification that read the bibs before the erasure does not undo them', function () {
    $enrollment = erasureEnrollment();
    $event = $enrollment->event;
    $person = FacePerson::factory()->for($event)->create();
    $read = erasureFace($enrollment, $person, '1867');
    erasureFace($enrollment, $person, '1867');
    $unread = erasureFace($enrollment, $person);
    app(IdentifyBibsByFace::class)->handle($event);
    $this->rekognition->finds([$read->rekognition_face_id => 99.1])->finds([$read->rekognition_face_id => 99.1])->accepts();

    // El titular borra sus caras justo después de que la identificación leyó los dorsales.
    $erased = false;
    DB::listen(function (QueryExecuted $query) use (&$erased): void {
        if (! $erased && str_contains($query->sql, 'from "bib_detections"') && str_contains($query->sql, 'face_erased_at')) {
            $erased = true;
            app(EraseFaceData::class)->handle('selfie');
        }
    });

    expect(app(IdentifyBibsByFace::class)->handle($event))->toBeTrue()
        ->and($erased)->toBeTrue()
        ->and($unread->photo->bibDetections()->sole()->source)->toBe(BibDetectionSource::Face)
        ->and($person->fresh()->bib_number)->toBe('1867');
});

test('the answer is the same when the face is in no event', function () {
    $enrollment = erasureEnrollment();
    $face = erasureFace($enrollment, FacePerson::factory()->for($enrollment->event)->create(), '7');
    $this->rekognition->finds();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])
        ->assertRedirect(route('face-data-erasure.show'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('faceDataErased', true);

    expect($this->rekognition->commandNames())->toBe(['SearchFacesByImage'])
        ->and($face->fresh())->not->toBeNull();
});

test('it only searches the events that still have faces', function () {
    $withFaces = erasureEnrollment();
    erasureFace($withFaces, FacePerson::factory()->for($withFaces->event)->create());
    $deleted = erasureEnrollment();
    erasureFace($deleted, FacePerson::factory()->for($deleted->event)->create());
    $deleted->event->forceFill(['faces_deleted_at' => now()])->save();
    erasureEnrollment();
    $this->rekognition->finds();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])->assertSessionHasNoErrors();

    expect($this->rekognition->commandNames())->toBe(['SearchFacesByImage'])
        ->and($this->rekognition->command('SearchFacesByImage')['CollectionId'])->toBe(FaceCollection::id($withFaces->event_id));
});

test('an event whose collection is gone is skipped', function () {
    $first = erasureEnrollment();
    erasureFace($first, FacePerson::factory()->for($first->event)->create());
    $second = erasureEnrollment();
    $face = erasureFace($second, FacePerson::factory()->for($second->event)->create());
    $this->rekognition->fails('ResourceNotFoundException')->finds([$face->rekognition_face_id => 99.0])->finds([$face->rekognition_face_id => 99.0])->accepts();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])->assertSessionHasNoErrors();

    expect($face->fresh())->toBeNull();
});

test('it sends Rekognition a reduced JPEG and keeps nothing of the selfie', function () {
    $enrollment = erasureEnrollment();
    erasureFace($enrollment, FacePerson::factory()->for($enrollment->event)->create());
    $this->rekognition->finds();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie(3000, 2000)])->assertSessionHasNoErrors();

    $bytes = $this->rekognition->command('SearchFacesByImage')['Image']['Bytes'];
    $size = getimagesizefromstring($bytes);

    expect($size[0])->toBe(1920)
        ->and($size[1])->toBe(1280)
        ->and($size['mime'])->toBe('image/jpeg');
});

test('it records the consent of each selfie, without an account', function () {
    $this->rekognition->finds();

    $this->withHeader('User-Agent', 'Teléfono de prueba')
        ->post(route('face-data-erasure.store'), ['selfie' => selfie(), 'email' => 'ana@example.com'])
        ->assertSessionHasNoErrors();

    $consent = FaceConsent::query()->sole();

    expect($consent->purpose)->toBe(FaceConsentPurpose::Erasure)
        ->and($consent->user_id)->toBeNull()
        ->and($consent->email)->toBe('ana@example.com')
        ->and($consent->event_id)->toBeNull()
        ->and($consent->consent_version)->toBe(config('photospeed.terms_version'))
        ->and($consent->ip)->toBe('127.0.0.1')
        ->and($consent->user_agent)->toBe('Teléfono de prueba')
        ->and($consent->consented_at)->not->toBeNull()
        ->and($consent->revoked_at)->toBeNull();
});

test('with an account the consent keeps the user and their email', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('face-data-erasure.store'), ['selfie' => selfie()])->assertSessionHasNoErrors();

    expect(FaceConsent::query()->sole())
        ->user_id->toBe($user->id)
        ->email->toBe($user->email);
});

test('a selfie without a face says so and erases nothing', function () {
    $enrollment = erasureEnrollment();
    $face = erasureFace($enrollment, FacePerson::factory()->for($enrollment->event)->create());
    $this->rekognition->fails('InvalidParameterException');

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])
        ->assertSessionHasErrors(['selfie' => 'No encontramos una cara en la foto. Sube una donde se vea bien tu cara.'])
        ->assertInertiaFlashMissing('faceDataErased');

    expect($face->fresh())->not->toBeNull()
        ->and(FaceConsent::query()->count())->toBe(1);
});

test('when Rekognition fails to delete the faces nothing of that event is erased', function () {
    Exceptions::fake();
    $enrollment = erasureEnrollment();
    $person = FacePerson::factory()->for($enrollment->event)->create();
    $face = erasureFace($enrollment, $person);
    $given = erasureFace($enrollment, $person);
    BibDetection::factory()->for($given->photo)->create(['source' => BibDetectionSource::Face, 'face_detection_id' => $given->id]);
    $this->rekognition->finds([$face->rekognition_face_id => 99.0])->finds([$face->rekognition_face_id => 99.0])->fails();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])
        ->assertSessionHasErrors(['selfie' => 'No pudimos terminar de borrar tus datos. Inténtalo de nuevo en unos minutos.']);

    expect(FaceDetection::query()->count())->toBe(2)
        ->and($person->fresh()->faces_erased_at)->toBeNull()
        ->and(BibDetection::query()->sole()->face_erased_at)->toBeNull();
    Exceptions::assertReported(fn (RekognitionException $exception) => $exception->getAwsErrorCode() === 'ThrottlingException');
});

test('what was erased in one event stays erased when another one fails', function () {
    Exceptions::fake();
    $first = erasureEnrollment();
    $erased = erasureFace($first, FacePerson::factory()->for($first->event)->create());
    $second = erasureEnrollment();
    $kept = erasureFace($second, FacePerson::factory()->for($second->event)->create());
    $this->rekognition
        ->finds([$erased->rekognition_face_id => 99.0])->finds([$kept->rekognition_face_id => 99.0])
        ->finds([$erased->rekognition_face_id => 99.0])->accepts()
        ->finds([$kept->rekognition_face_id => 99.0])->fails();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])
        ->assertSessionHasErrors('selfie')
        ->assertInertiaFlashMissing('faceDataErased');

    expect($erased->fresh())->toBeNull()
        ->and($kept->fresh())->not->toBeNull();
});

test('a new face of the person that waits to join them is erased too', function () {
    $enrollment = erasureEnrollment();
    $person = FacePerson::factory()->for($enrollment->event)->create();
    $face = erasureFace($enrollment, $person);
    // Una foto suya ya registrada en Rekognition que espera el candado para unirse a su persona.
    $waiting = erasureFace($enrollment, null);
    $this->rekognition
        ->finds([$face->rekognition_face_id => 99.0])
        ->finds([$face->rekognition_face_id => 99.0, $waiting->rekognition_face_id => 98.0])
        ->accepts();

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie()])->assertSessionHasNoErrors();

    expect(FaceDetection::query()->exists())->toBeFalse()
        ->and($this->rekognition->command('DeleteFaces')['FaceIds'])->toEqualCanonicalizing([$face->rekognition_face_id, $waiting->rekognition_face_id]);
});

test('it validates the selfie and the email', function (array $data, string $field) {
    $this->post(route('face-data-erasure.store'), $data)->assertSessionHasErrors($field);

    expect($this->rekognition->commands)->toBe([])
        ->and(FaceConsent::query()->exists())->toBeFalse();
})->with([
    'without a selfie' => [[], 'selfie'],
    'not an image' => [['selfie' => UploadedFile::fake()->create('selfie.pdf', 100, 'application/pdf')], 'selfie'],
    'too heavy' => [['selfie' => UploadedFile::fake()->image('selfie.jpg')->size(21 * 1024)], 'selfie'],
    'a wrong email' => [['selfie' => UploadedFile::fake()->image('selfie.jpg'), 'email' => 'ana'], 'email'],
]);

test('an image that cannot be read says so', function () {
    $broken = UploadedFile::fake()->createWithContent('selfie.jpg', "\xFF\xD8\xFF\xE0 not really a photo");

    $this->post(route('face-data-erasure.store'), ['selfie' => $broken])
        ->assertSessionHasErrors(['selfie' => 'No pudimos leer la foto. Prueba con otra.']);

    expect($this->rekognition->commands)->toBe([]);
});

test('it allows thirty tries an hour from the same address', function () {
    foreach (range(1, 30) as $try) {
        $this->post(route('face-data-erasure.store'), ['selfie' => selfie(40, 40)])->assertSessionHasNoErrors();
    }

    $this->post(route('face-data-erasure.store'), ['selfie' => selfie(40, 40)])
        ->assertSessionHasErrors(['selfie' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.']);

    expect(FaceConsent::query()->count())->toBe(30);
});
