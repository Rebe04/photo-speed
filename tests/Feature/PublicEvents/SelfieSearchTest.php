<?php

use App\Enums\EventStatus;
use App\Enums\FaceConsentPurpose;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceConsent;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Models\User;
use App\Support\FaceCollection;
use App\Support\SelfieMatch;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeRekognition;

/**
 * Búsqueda por selfie en el evento (1.12b, §5.1 y §6): con cuenta o sin
 * ella, en la colección del evento. Muestra las fotos de su persona, también
 * las que no tienen su dorsal legible, y le ofrece su paquete.
 */
beforeEach(function () {
    $this->rekognition = FakeRekognition::bind();
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
});

/**
 * Una foto lista del evento con una cara de la persona (o sin persona, una
 * borrosa) y, si se leyó, su dorsal confirmado.
 *
 * @param  array<string, mixed>  $attributes
 */
function selfieFace(EventPhotographer $enrollment, ?FacePerson $person, ?string $bib = null, array $attributes = []): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create($attributes);
    $face = FaceDetection::factory()->for($photo)->create(['face_person_id' => $person?->id]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib, 'face_detection_id' => $face->id]);
    }

    return $face;
}

function searchSelfie(): UploadedFile
{
    return UploadedFile::fake()->image('selfie.jpg', 800, 1000);
}

test('the event page offers the selfie search while the event has photos and faces', function () {
    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.selfieSearch', false));

    selfieFace($this->enrollment, null);

    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.selfieSearch', true));

    $this->event->forceFill(['faces_deleted_at' => now()])->save();

    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.selfieSearch', false));
});

test('a person without a bib gets every photo with their face and the package of their face', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $first = selfieFace($this->enrollment, $person, attributes: ['taken_at' => '2026-10-20 08:10:00']);
    $second = selfieFace($this->enrollment, $person, attributes: ['taken_at' => '2026-10-20 08:00:00']);
    selfieFace($this->enrollment, FacePerson::factory()->for($this->event)->create(), '42');

    $this->rekognition->finds([$first->rekognition_face_id => 99.5]);

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertRedirect(route('events.selfie.show', $this->event))
        ->assertSessionHasNoErrors()
        ->assertSessionHas(SelfieMatch::sessionKey($this->event->id), ['people' => [$person->id], 'faces' => []]);

    $search = $this->rekognition->command('SearchFacesByImage');

    expect($search['CollectionId'])->toBe(FaceCollection::id($this->event->id))
        ->and($search['FaceMatchThreshold'])->toBe(95)
        ->and($search['QualityFilter'])->toBe('NONE');

    $this->get(route('events.selfie.show', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/selfie')
            ->where('event.slug', $this->event->slug)
            ->where('package', ['bib' => null, 'person' => $person->id])
            ->where('photos.0.id', $second->photo_id)
            ->where('photos.1.id', $first->photo_id)
            ->has('photos', 2)
            ->has('otherPhotos', 0));
});

test('a person with a bib gets their face and their bib read without a face, not their bib on someone else', function () {
    $person = FacePerson::factory()->for($this->event)->create(['bib_number' => '1867']);
    $face = selfieFace($this->enrollment, $person, '1867');
    // De espalda: sin su cara, con su dorsal.
    $back = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($back)->create(['bib_number' => '1867']);
    // Su cara, sin el dorsal confirmado: es su foto (1.36).
    $unconfirmed = selfieFace($this->enrollment, $person);
    BibDetection::factory()->suggested()->for($unconfirmed->photo)->create(['bib_number' => '1867']);
    // Su número unido a la cara de otra persona, en una foto de grupo.
    $other = FacePerson::factory()->for($this->event)->create();
    $someoneElse = selfieFace($this->enrollment, $other, '1867');

    $this->rekognition->finds([$face->rekognition_face_id => 99.0]);
    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()]);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package', ['bib' => '1867', 'person' => $person->id])
            ->where('photos', fn ($photos) => collect($photos)->pluck('id')->sort()->values()->all() === collect([$face->photo_id, $back->id, $unconfirmed->photo_id])->sort()->values()->all())
            ->where('otherPhotos.0.id', $someoneElse->photo_id)
            ->has('otherPhotos', 1));
});

test('the package is of the most similar person and the other matches are sold loose', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $other = FacePerson::factory()->for($this->event)->create(['bib_number' => '77']);
    $best = selfieFace($this->enrollment, $person);
    $second = selfieFace($this->enrollment, $other, '77');
    $blurry = selfieFace($this->enrollment, null);
    // Otra persona del evento, que el selfie no encontró.
    selfieFace($this->enrollment, FacePerson::factory()->for($this->event)->create());

    $this->rekognition->finds([
        $second->rekognition_face_id => 96.0,
        $blurry->rekognition_face_id => 97.5,
        $best->rekognition_face_id => 99.9,
    ]);

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertSessionHas(SelfieMatch::sessionKey($this->event->id), ['people' => [$person->id, $other->id], 'faces' => [$blurry->id]]);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package', ['bib' => null, 'person' => $person->id])
            ->where('photos.0.id', $best->photo_id)
            ->has('photos', 1)
            ->where('otherPhotos', fn ($photos) => collect($photos)->pluck('id')->sort()->values()->all() === collect([$second->photo_id, $blurry->photo_id])->sort()->values()->all())
            ->has('otherPhotos', 2));
});

test('only blurry faces without a person show their photos without a package', function () {
    $blurry = selfieFace($this->enrollment, null);
    $this->rekognition->finds([$blurry->rekognition_face_id => 98.0]);

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()]);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package', null)
            ->has('photos', 0)
            ->where('otherPhotos.0.id', $blurry->photo_id));
});

test('only ready photos are shown, and the new photos of the person join later', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $face = selfieFace($this->enrollment, $person);
    selfieFace($this->enrollment, $person, attributes: ['status' => PhotoStatus::Hidden]);
    $this->rekognition->finds([$face->rekognition_face_id => 99.0]);

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()]);
    $this->get(route('events.selfie.show', $this->event))->assertInertia(fn (Assert $page) => $page->has('photos', 1));

    $later = selfieFace($this->enrollment, $person);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->has('photos', 2)->where('photos.1.id', $later->photo_id));
});

test('a face of another event is never shown', function () {
    $otherEnrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
    $elsewhere = selfieFace($otherEnrollment, FacePerson::factory()->for($otherEnrollment->event)->create());
    $this->rekognition->finds([$elsewhere->rekognition_face_id => 99.0]);

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertSessionHas(SelfieMatch::sessionKey($this->event->id), ['people' => [], 'faces' => []]);

    $this->get(route('events.selfie.show', $otherEnrollment->event))->assertRedirect(route('events.show', $otherEnrollment->event));
});

test('without matches the page says so', function () {
    $this->rekognition->finds();

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()]);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package', null)
            ->has('photos', 0)
            ->has('otherPhotos', 0));
});

test('an event that does not register faces yet finds nothing', function () {
    $this->rekognition->fails('ResourceNotFoundException');

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertRedirect(route('events.selfie.show', $this->event))
        ->assertSessionHasNoErrors();
});

test('the results page without a search goes back to the event page', function () {
    $this->get(route('events.selfie.show', $this->event))->assertRedirect(route('events.show', $this->event));
});

test('it records the consent with the event, with or without an account', function () {
    $this->rekognition->finds()->finds();

    $this->withHeader('User-Agent', 'Teléfono de prueba')
        ->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()]);

    $user = User::factory()->create();
    $this->actingAs($user)->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()]);

    [$anonymous, $withAccount] = FaceConsent::query()->orderBy('id')->get();

    expect($anonymous->purpose)->toBe(FaceConsentPurpose::Search)
        ->and($anonymous->event_id)->toBe($this->event->id)
        ->and($anonymous->user_id)->toBeNull()
        ->and($anonymous->email)->toBeNull()
        ->and($anonymous->consent_version)->toBe(config('photospeed.terms_version'))
        ->and($anonymous->ip)->toBe('127.0.0.1')
        ->and($anonymous->user_agent)->toBe('Teléfono de prueba')
        ->and($withAccount->user_id)->toBe($user->id)
        ->and($withAccount->email)->toBe($user->email);
});

test('it sends Rekognition a reduced JPEG and stores nothing of the selfie', function () {
    Storage::fake('local');
    Storage::fake(config('photospeed.media_disk'));
    $this->rekognition->finds();

    $this->post(route('events.selfie.store', $this->event), ['selfie' => UploadedFile::fake()->image('selfie.jpg', 3000, 2000)]);

    $size = getimagesizefromstring($this->rekognition->command('SearchFacesByImage')['Image']['Bytes']);

    expect($size[0])->toBe(1920)
        ->and($size[1])->toBe(1280)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(Storage::disk(config('photospeed.media_disk'))->allFiles())->toBe([]);
});

test('a selfie without a face says so', function () {
    $this->rekognition->fails('InvalidParameterException');

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertSessionHasErrors(['selfie' => 'No encontramos una cara en la foto. Sube una donde se vea bien tu cara.'])
        ->assertSessionMissing(SelfieMatch::sessionKey($this->event->id));
});

test('when Rekognition fails it asks to try again', function () {
    Exceptions::fake();
    $this->rekognition->fails();

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertSessionHasErrors(['selfie' => 'No pudimos buscar tus fotos. Inténtalo de nuevo en unos minutos.']);

    Exceptions::assertReported(fn (RekognitionException $exception) => $exception->getAwsErrorCode() === 'ThrottlingException');
});

test('it validates the selfie', function (array $data) {
    $this->post(route('events.selfie.store', $this->event), $data)->assertSessionHasErrors('selfie');

    expect(FaceConsent::query()->count())->toBe(0);
})->with([
    'missing' => [[]],
    'not an image' => [['selfie' => UploadedFile::fake()->create('selfie.pdf', 100, 'application/pdf')]],
    'too heavy' => [['selfie' => UploadedFile::fake()->image('selfie.jpg')->size(20 * 1024 + 1)]],
]);

test('after the face data is deleted the event has no selfie search', function () {
    $this->event->forceFill(['faces_deleted_at' => now()])->save();

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertSessionHasErrors(['selfie' => 'La búsqueda por selfie ya no está disponible en este evento.']);

    expect(FaceConsent::query()->count())->toBe(0)
        ->and($this->rekognition->commands)->toBe([]);
});

test('a draft event has no selfie search', function () {
    $draft = Event::factory()->withRules()->create();

    $this->post(route('events.selfie.store', $draft), ['selfie' => searchSelfie()])->assertNotFound();
    $this->get(route('events.selfie.show', $draft))->assertNotFound();
});

test('it allows a hundred searches an hour from the same address', function () {
    // Cada intento cuenta, también el que no pasa la validación (1.22: el festival).
    for ($i = 0; $i < 99; $i++) {
        $this->post(route('events.selfie.store', $this->event))->assertSessionHasErrors('selfie');
    }

    $this->rekognition->finds();
    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])->assertSessionHasNoErrors();

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])
        ->assertSessionHasErrors(['selfie' => 'Lo intentaste muchas veces. Inténtalo de nuevo en una hora.']);
});

test('every selfie leaves its consent, also when it finds no face or Rekognition fails', function () {
    Exceptions::fake();
    $this->rekognition->fails('InvalidParameterException')->fails();

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])->assertSessionHasErrors('selfie');
    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])->assertSessionHasErrors('selfie');

    expect(FaceConsent::query()->where('purpose', FaceConsentPurpose::Search)->count())->toBe(2);
});

test('if their person no longer exists, the next one found is theirs', function () {
    $gone = FacePerson::factory()->for($this->event)->create();
    $next = FacePerson::factory()->for($this->event)->create();
    $face = selfieFace($this->enrollment, $next);
    $gone->delete();

    $this->withSession([SelfieMatch::sessionKey($this->event->id) => ['people' => [$gone->id, $next->id], 'faces' => []]])
        ->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package', ['bib' => null, 'person' => $next->id])
            ->where('photos.0.id', $face->photo_id));
});

test('after the face data is deleted a search in the session offers no package without photos', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $face = selfieFace($this->enrollment, $person);
    $face->delete();
    $this->event->forceFill(['faces_deleted_at' => now()])->save();

    $this->withSession([SelfieMatch::sessionKey($this->event->id) => ['people' => [$person->id], 'faces' => []]])
        ->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package', null)
            ->where('event.selfieSearch', false)
            ->has('photos', 0));
});

test('the bib package only takes photos of that bib in this event', function () {
    $person = FacePerson::factory()->for($this->event)->create(['bib_number' => '1867']);
    $face = selfieFace($this->enrollment, $person, '1867');
    $otherEnrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
    $elsewhere = Photo::factory()->uploadedBy($otherEnrollment)->ready()->create();
    BibDetection::factory()->for($elsewhere)->create(['bib_number' => '1867']);

    $this->withSession([SelfieMatch::sessionKey($this->event->id) => ['people' => [$person->id], 'faces' => []]])
        ->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('photos.0.id', $face->photo_id)
            ->has('photos', 1)
            ->has('otherPhotos', 0));
});

test('after the end of sales the selfie still finds the photos', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    $face = selfieFace($this->enrollment, $person);
    $this->event->rules->update(['sales_end_at' => now()->subDay()]);
    $this->rekognition->finds([$face->rekognition_face_id => 99.0]);

    $this->post(route('events.selfie.store', $this->event), ['selfie' => searchSelfie()])->assertSessionHasNoErrors();

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.salesEnded', true)
            ->where('photos.0.id', $face->photo_id));
});
