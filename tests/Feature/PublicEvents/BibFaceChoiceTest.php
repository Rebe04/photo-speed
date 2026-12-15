<?php

use App\Enums\BibDetectionSource;
use App\Enums\EventStatus;
use App\Enums\OrderItemType;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Support\BibFaceChoice;
use App\Support\BibFaceChoices;
use App\Support\PackagePhotos;
use App\Support\SelfieMatch;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * «¿Cuál eres tú?» (§4.3, tarea 1.36): la cara manda y el dorsal solo
 * busca. Con caras, quien busca su dorsal elige la suya, y su paquete son
 * las fotos de su cara y las de su dorsal leído sin cara.
 */
beforeEach(function () {
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
});

/**
 * Una foto lista con la cara de esa persona y, si se leyó, ese dorsal
 * unido a su cara.
 */
function bibFaceInPhoto(EventPhotographer $enrollment, FacePerson $person, ?string $bib = null, int $width = 96): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $face = FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id, 'width_px' => $width]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib, 'face_detection_id' => $face->id]);
    }

    return $face;
}

/**
 * Una foto lista con ese dorsal y sin ninguna cara (de espalda, de lejos).
 */
function bibWithoutFace(EventPhotographer $enrollment, string $bib): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

    return $photo;
}

/**
 * @return array<string, mixed>
 */
function bibFaceSession(Event $event, string $bib, FacePerson $person): array
{
    return [BibFaceChoices::sessionKey($event->id) => [(new BibFaceChoice($bib, $person->id))->toArray()]];
}

/**
 * @param  list<array<string, mixed>>  $items
 */
function bibFaceCheckout(Event $event, array $items): TestResponse
{
    test()->post(route('events.cart.store', $event), ['items' => $items]);

    return test()->get(route('events.checkout.show', $event));
}

test('a bib without faces shows its photos and sells the package of the bib, as before', function () {
    $photo = bibWithoutFace($this->enrollment, '6');

    $this->get(route('events.results', [$this->event, 'dorsal' => '006']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/results')
            ->where('faces', [])
            ->where('chosen', null)
            ->where('package', ['bib' => '6', 'person' => null])
            ->where('photos.0.id', $photo->id));
});

test('a bib with faces asks which one is you, from the most readings, without the id of the person', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    $friend = FacePerson::factory()->for($this->event)->create();
    $big = bibFaceInPhoto($this->enrollment, $runner, '6', width: 200);
    bibFaceInPhoto($this->enrollment, $runner, '6');
    $friendFace = bibFaceInPhoto($this->enrollment, $friend, '6');

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('faces', 2)
            ->where('faces.0.face', $big->id)
            ->where('faces.0.photoCount', 2)
            ->missing('faces.0.person')
            ->where('faces.0.crop.bbox', $big->bbox)
            ->where('faces.1.face', $friendFace->id)
            ->where('package', null)
            ->where('photos', []));
});

test('the bib that the face spread to other photos does not make a face of the bib', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    $face = bibFaceInPhoto($this->enrollment, $runner);
    BibDetection::factory()->for($face->photo)->create(['bib_number' => '6', 'face_detection_id' => $face->id, 'source' => BibDetectionSource::Face]);
    // Y una lectura descartada tampoco.
    $rejected = bibFaceInPhoto($this->enrollment, FacePerson::factory()->for($this->event)->create());
    BibDetection::factory()->rejected()->for($rejected->photo)->create(['bib_number' => '6', 'face_detection_id' => $rejected->id]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page->where('faces', []));
});

test('the face shown is one with the bib read on it, not the biggest one of someone the face joined', function () {
    // La persona juntó a la corredora del 172 con otra que se le parece (1.37).
    $runner = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, width: 300);
    $read = bibFaceInPhoto($this->enrollment, $runner, '172', width: 90);
    bibFaceInPhoto($this->enrollment, $runner, '172', width: 60);

    $this->get(route('events.results', [$this->event, 'dorsal' => '172']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('faces', 1)
            ->where('faces.0.face', $read->id)
            ->where('faces.0.photoCount', 3));
});

test('a person with another bib assigned by hand is not a face of this bib', function () {
    // El «026» leído sobre la cara del 319 en una foto de grupo.
    $runner = FacePerson::factory()->for($this->event)->create();
    $own = bibFaceInPhoto($this->enrollment, $runner, '26');
    $other = FacePerson::factory()->for($this->event)->create(['assigned_bib_number' => '319']);
    bibFaceInPhoto($this->enrollment, $other, '26');
    bibFaceInPhoto($this->enrollment, $other, '26');

    $this->get(route('events.results', [$this->event, 'dorsal' => '26']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('faces', 1)
            ->where('faces.0.face', $own->id));
});

test('a bib assigned by hand shows only the assigned people', function () {
    $assigned = FacePerson::factory()->for($this->event)->create(['assigned_bib_number' => '6']);
    $face = bibFaceInPhoto($this->enrollment, $assigned);
    bibFaceInPhoto($this->enrollment, FacePerson::factory()->for($this->event)->create(), '6');

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('faces', 1)
            ->where('faces.0.face', $face->id));
});

test('choosing a face shows its photos and the bib read without a face, and the rest apart', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    $friend = FacePerson::factory()->for($this->event)->create();
    $mine = bibFaceInPhoto($this->enrollment, $runner, '6');
    // Su cara sin el dorsal legible: es su foto.
    $noBib = bibFaceInPhoto($this->enrollment, $runner);
    $back = bibWithoutFace($this->enrollment, '6');
    // Su número quedó en la cara de otra persona: va aparte.
    $friendFace = bibFaceInPhoto($this->enrollment, $friend, '6');

    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '006', 'face' => $mine->id])
        ->assertRedirect(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertSessionHas(BibFaceChoices::sessionKey($this->event->id), [['bib' => '6', 'person' => $runner->id]]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('faces', [])
            ->where('chosen.face', $mine->id)
            ->where('package', ['bib' => '6', 'person' => $runner->id])
            ->where('photos', fn ($photos) => collect($photos)->pluck('id')->sort()->values()->all() === collect([$mine->photo_id, $noBib->photo_id, $back->id])->sort()->values()->all())
            ->has('otherPhotos', 1)
            ->where('otherPhotos.0.id', $friendFace->photo_id));
});

test('a face that is not of the bib is not chosen', function () {
    $stranger = bibFaceInPhoto($this->enrollment, FacePerson::factory()->for($this->event)->create(), '8');
    bibFaceInPhoto($this->enrollment, FacePerson::factory()->for($this->event)->create(), '6');

    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '6', 'face' => $stranger->id])
        ->assertRedirect(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertSessionHasErrors('face')
        ->assertSessionMissing(BibFaceChoices::sessionKey($this->event->id));
});

test('«No soy yo» asks again', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, '6');
    $this->withSession(bibFaceSession($this->event, '6', $runner));

    $this->delete(route('events.results.face.destroy', $this->event), ['dorsal' => '6'])
        ->assertRedirect(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertSessionMissing(BibFaceChoices::sessionKey($this->event->id));
});

test('«No soy yo» forgets only the face of that bib', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    $brother = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, '6');
    $his = bibFaceInPhoto($this->enrollment, $brother, '9');
    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '6', 'face' => bibFaceInPhoto($this->enrollment, $runner, '6')->id]);
    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '9', 'face' => $his->id]);

    $this->delete(route('events.results.face.destroy', $this->event), ['dorsal' => '6'])
        ->assertSessionHas(BibFaceChoices::sessionKey($this->event->id), [['bib' => '9', 'person' => $brother->id]]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '9']))
        ->assertInertia(fn (Assert $page) => $page->where('chosen.face', $his->id));
});

test('choosing again for the same bib replaces its face', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    $friend = FacePerson::factory()->for($this->event)->create();
    $mine = bibFaceInPhoto($this->enrollment, $runner, '6');
    $friendFace = bibFaceInPhoto($this->enrollment, $friend, '6');

    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '6', 'face' => $mine->id]);
    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '6', 'face' => $friendFace->id])
        ->assertSessionHas(BibFaceChoices::sessionKey($this->event->id), [['bib' => '6', 'person' => $friend->id]]);

    bibFaceCheckout($this->event, [['id' => 'package-6', 'type' => 'package', 'bib' => '6', 'person' => $runner->id]])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.reason', 'Este paquete no es de tu última búsqueda. Vuelve a buscarte para comprarlo.'));
});

test('the packages of the faces chosen for two bibs are bought in one order', function () {
    // Una mamá que compra los paquetes de sus dos hijos.
    $first = FacePerson::factory()->for($this->event)->create();
    $second = FacePerson::factory()->for($this->event)->create();
    $firstFace = bibFaceInPhoto($this->enrollment, $first, '6');
    $secondFace = bibFaceInPhoto($this->enrollment, $second, '9');

    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '6', 'face' => $firstFace->id]);
    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '9', 'face' => $secondFace->id]);

    // Volver al primero sigue mostrando su cara.
    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page->where('chosen.face', $firstFace->id));

    $summary = bibFaceCheckout($this->event, [
        ['id' => 'package-6', 'type' => 'package', 'bib' => '6', 'person' => $first->id],
        ['id' => 'package-9', 'type' => 'package', 'bib' => '9', 'person' => $second->id],
    ])->assertInertia(fn (Assert $page) => $page
        ->where('removed', [])
        ->has('lines', 2)
        ->where('lines.0.person', $first->id)
        ->where('lines.1.person', $second->id));

    $this->post(route('events.checkout.confirm', $this->event), [
        'email' => 'mama@example.com',
        'terms' => '1',
        'quote' => $summary->viewData('page')['props']['quote'],
    ])->assertSessionHasNoErrors();

    expect(OrderItem::query()->where('type', OrderItemType::Package)->orderBy('id')->pluck('face_person_id')->all())
        ->toBe([$first->id, $second->id]);
});

test('the package of the selfie goes with the packages of the bibs in one order', function () {
    // El papá se busca con su selfie; a sus hijos, por dorsal: uno con caras
    // y otro sin ninguna.
    $dad = FacePerson::factory()->for($this->event)->create();
    $son = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $dad);
    $sonFace = bibFaceInPhoto($this->enrollment, $son, '6');
    bibWithoutFace($this->enrollment, '9');
    $this->withSession([SelfieMatch::sessionKey($this->event->id) => ['people' => [$dad->id], 'faces' => []]]);
    $this->post(route('events.results.face.store', $this->event), ['dorsal' => '6', 'face' => $sonFace->id]);

    bibFaceCheckout($this->event, [
        ['id' => 'package-dad', 'type' => 'package', 'person' => $dad->id],
        ['id' => 'package-6', 'type' => 'package', 'bib' => '6', 'person' => $son->id],
        ['id' => 'package-9', 'type' => 'package', 'bib' => '9'],
    ])->assertInertia(fn (Assert $page) => $page
        ->where('removed', [])
        ->has('lines', 3)
        ->where('lines.0.person', $dad->id)
        ->where('lines.1.person', $son->id)
        ->where('lines.2.bib', '9'));
});

test('a session from before keeps its face', function () {
    // Antes se guardaba una sola cara por evento, sin lista.
    $runner = FacePerson::factory()->for($this->event)->create();
    $mine = bibFaceInPhoto($this->enrollment, $runner, '6');
    $this->withSession([BibFaceChoices::sessionKey($this->event->id) => ['bib' => '6', 'person' => $runner->id]]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page->where('chosen.face', $mine->id));
});

test('the session keeps the faces of the last bibs, not all of them', function () {
    $choices = BibFaceChoices::fromSession(null);

    foreach (range(1, BibFaceChoices::MAX + 1) as $bib) {
        $choices = $choices->with(new BibFaceChoice((string) $bib, $bib));
    }

    expect($choices->all())->toHaveCount(BibFaceChoices::MAX)
        ->and($choices->for('1'))->toBeNull()
        ->and($choices->for((string) (BibFaceChoices::MAX + 1))?->person)->toBe(BibFaceChoices::MAX + 1);
});

test('a choice for another bib does not show its photos', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, '6');
    bibFaceInPhoto($this->enrollment, $runner, '9');
    $this->withSession(bibFaceSession($this->event, '9', $runner));

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page->where('chosen', null)->has('faces', 1));
});

test('the package of a bib with faces is bought by choosing the face', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, '6');

    bibFaceCheckout($this->event, [['id' => 'package-6', 'type' => 'package', 'bib' => '6']])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.reason', 'Elige tu cara para comprar el paquete del dorsal 6.'));
});

test('the chosen face buys its package, with the bib and the person, and only the photos it covers', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    $friend = FacePerson::factory()->for($this->event)->create();
    $mine = bibFaceInPhoto($this->enrollment, $runner, '6');
    $back = bibWithoutFace($this->enrollment, '6');
    $friendFace = bibFaceInPhoto($this->enrollment, $friend, '6');
    $this->withSession(bibFaceSession($this->event, '6', $runner));

    $summary = bibFaceCheckout($this->event, [
        ['id' => 'package-6', 'type' => 'package', 'bib' => '6', 'person' => $runner->id],
        // La foto de la otra persona se compra suelta: el paquete no la cubre.
        ['id' => "photo-{$friendFace->photo_id}", 'type' => 'photo', 'photo' => $friendFace->photo_id],
    ])->assertInertia(fn (Assert $page) => $page
        ->has('lines', 2)
        ->where('lines.0.bib', '6')
        ->where('lines.0.person', $runner->id)
        ->where('lines.1.type', 'photo'));

    $covered = PackagePhotos::query($this->event->id, '6', $runner->id)->pluck('id')->sort()->values()->all();

    expect($covered)->toBe(collect([$mine->photo_id, $back->id])->sort()->values()->all());

    $this->post(route('events.checkout.confirm', $this->event), [
        'email' => 'corredora@example.com',
        'terms' => '1',
        'quote' => $summary->viewData('page')['props']['quote'],
    ])->assertSessionHasNoErrors();

    $item = OrderItem::query()->where('type', OrderItemType::Package)->sole();

    expect($item->bib_number)->toBe('6')
        ->and($item->face_person_id)->toBe($runner->id)
        ->and($item->photos()->pluck('photos.id')->sort()->values()->all())->toBe($covered);
});

test('the package of a face nobody chose in this session is not sold', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, '6');

    bibFaceCheckout($this->event, [['id' => 'package-6', 'type' => 'package', 'bib' => '6', 'person' => $runner->id]])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.reason', 'Tu búsqueda venció. Vuelve a buscar tu dorsal o búscate con un selfie para comprar este paquete.'));
});

test('an event that deleted its faces sells the package of the bib, as before', function () {
    $runner = FacePerson::factory()->for($this->event)->create();
    bibFaceInPhoto($this->enrollment, $runner, '6');
    $this->event->forceFill(['faces_deleted_at' => now()])->save();

    $this->get(route('events.results', [$this->event, 'dorsal' => '6']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('faces', [])
            ->where('package', ['bib' => '6', 'person' => null]));
});
