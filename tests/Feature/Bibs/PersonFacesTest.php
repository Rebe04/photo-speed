<?php

use App\Actions\Bibs\GetBibPeople;
use App\Actions\Faces\IdentifyBibsByFace;
use App\Enums\BibDetectionSource;
use App\Enums\OrderItemType;
use App\Enums\Role;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Separar caras de una persona (tarea 1.37): Rekognition juntó a dos
 * corredoras parecidas (la misma gorra, las mismas gafas) y el dorsal de una
 * llegaba a las fotos de la otra.
 */
function splitFaceInPhoto(EventPhotographer $enrollment, FacePerson $person, ?string $bib = null, int $width = 96, ?string $takenAt = null): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['taken_at' => $takenAt]);
    $face = FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id, 'width_px' => $width]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib, 'face_detection_id' => $face->id]);
    }

    return $face;
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->enrollment = EventPhotographer::factory()
        ->for(Event::factory()->published(['bib_min' => 1, 'bib_max' => 999, 'bib_digits' => 3]))
        ->create();
    $this->event = $this->enrollment->event;
    $this->organizer = $this->event->organizer;
    $this->person = FacePerson::factory()->for($this->event)->create();
    $this->split = fn (array $faces, ?FacePerson $person = null) => $this->post(
        route('organizer.events.bibs.people.split.store', [$this->event, $person ?? $this->person]),
        ['faces' => array_map(fn (FaceDetection $face): int => $face->id, $faces)],
    );
});

test('the organizer finds the people of a bib, from the most readings on their faces, before cutting the list', function () {
    // Como el 026: la que más lo tiene leído tiene el id más alto que las 24 primeras.
    collect(range(1, GetBibPeople::MAX_PEOPLE))->each(fn () => splitFaceInPhoto($this->enrollment, FacePerson::factory()->for($this->event)->create(), '26'));
    $runner = FacePerson::factory()->for($this->event)->create();
    splitFaceInPhoto($this->enrollment, $runner, '26');
    splitFaceInPhoto($this->enrollment, $runner, '26');
    // Con otro dorsal asignado a mano: el 26 quedó sobre su cara en una foto de grupo.
    $other = FacePerson::factory()->for($this->event)->create(['assigned_bib_number' => '319']);
    splitFaceInPhoto($this->enrollment, $other, '26');
    splitFaceInPhoto($this->enrollment, $other, '26');
    splitFaceInPhoto($this->enrollment, $other, '26');

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.people.index', [$this->event, 'bib' => '026']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/bib-people')
            ->where('bib', '26')
            ->has('people', GetBibPeople::MAX_PEOPLE)
            ->where('people.0.id', $runner->id)
            ->where('people.0.readBib', '26')
            ->where('people.0.readCount', 2)
            ->where('people.0.faceCount', 2)
            ->where('people', fn ($people) => collect($people)->doesntContain('id', $other->id)));
});

test('a bib assigned by hand lists only the people that have it, as the buyer sees it', function () {
    // Como el 202: la otra persona tiene el número leído una vez y su propio dorsal asignado.
    $runner = FacePerson::factory()->for($this->event)->create(['assigned_bib_number' => '202']);
    splitFaceInPhoto($this->enrollment, $runner, '202');
    splitFaceInPhoto($this->enrollment, $runner, '202');
    splitFaceInPhoto($this->enrollment, $this->person, '202');
    $given = FacePerson::factory()->for($this->event)->create(['bib_number' => '202']);
    splitFaceInPhoto($this->enrollment, $given);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.people.index', [$this->event, 'bib' => '202']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('people', 1)
            ->where('people.0.id', $runner->id)
            ->where('people.0.assigned', true));

    // Sin nadie asignado: las de la lectura primero y al final la que lo recibió de la cara.
    $runner->forceFill(['assigned_bib_number' => null])->save();

    $this->get(route('organizer.events.bibs.people.index', [$this->event, 'bib' => '202']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('people', 3)
            ->where('people.0.id', $runner->id)
            ->where('people.1.id', $this->person->id)
            ->where('people.2.id', $given->id)
            ->where('people.2.readCount', 0));
});

test('the page of a person lists its faces in the order of the photos with what the OCR read on each one', function () {
    $late = splitFaceInPhoto($this->enrollment, $this->person, '172', takenAt: '2026-11-15 08:30:00');
    $early = splitFaceInPhoto($this->enrollment, $this->person, takenAt: '2026-11-15 07:10:00');
    // Lo que repartió la cara y lo descartado no cuentan como leído.
    BibDetection::factory()->for($early->photo)->create(['bib_number' => '172', 'face_detection_id' => $early->id, 'source' => BibDetectionSource::Face]);
    BibDetection::factory()->rejected()->for($early->photo)->create(['bib_number' => '26', 'face_detection_id' => $early->id]);
    $this->person->forceFill(['bib_number' => '172'])->save();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.people.show', [$this->event, $this->person]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/bib-person')
            ->where('person.bib', '172')
            ->where('person.faceCount', 2)
            ->where('person.readCount', 1)
            ->where('person.origin', null)
            ->where('splits', [])
            ->where('faces.0.id', $early->id)
            ->where('faces.0.readBibs', [])
            ->where('faces.1.id', $late->id)
            ->where('faces.1.readBibs', ['172'])
            ->has('faces.1.imageUrl'));
});

test('the admin opens the same page and another organizer cannot', function () {
    splitFaceInPhoto($this->enrollment, $this->person);

    $this->actingAs(User::factory()->create()->assignRole(Role::Admin))
        ->get(route('admin.events.bibs.people.show', [$this->event, $this->person]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/bibs/person'));

    $this->actingAs(User::factory()->create()->assignRole(Role::Organizer))
        ->get(route('organizer.events.bibs.people.show', [$this->event, $this->person]))
        ->assertForbidden();
});

test('a person of another event is not found', function () {
    $other = FacePerson::factory()->create();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.people.show', [$this->event, $other]))
        ->assertNotFound();
});

test('splitting the chosen faces makes them a new person and runs the identification by face again', function () {
    Queue::fake();
    $keep = splitFaceInPhoto($this->enrollment, $this->person, '172');
    $other = splitFaceInPhoto($this->enrollment, $this->person);
    $another = splitFaceInPhoto($this->enrollment, $this->person);

    $this->actingAs($this->organizer);
    ($this->split)([$other, $another])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '2 caras quedaron como otra persona. Sus fotos se actualizan en un par de minutos.']);

    $split = FacePerson::query()->where('split_from_id', $this->person->id)->sole();

    expect($split->event_id)->toBe($this->event->id)
        ->and($split->split_by)->toBe($this->organizer->id)
        ->and($split->split_at)->not->toBeNull()
        ->and($split->bib_number)->toBeNull()
        ->and($other->refresh()->face_person_id)->toBe($split->id)
        ->and($another->refresh()->face_person_id)->toBe($split->id)
        ->and($keep->refresh()->face_person_id)->toBe($this->person->id);
    Queue::assertPushed(IdentifyBibsByFaceJob::class);

    $this->get(route('organizer.events.bibs.people.show', [$this->event, $this->person]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('person.faceCount', 1)
            ->has('splits', 1)
            ->where('splits.0.id', $split->id)
            ->where('splits.0.faceCount', 2));

    $this->get(route('organizer.events.bibs.people.show', [$this->event, $split]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('person.origin.id', $this->person->id)
            ->where('person.splitBy', $this->organizer->name));
});

test('the new person loses the bib that the face gave it, and joining them back gives it again', function () {
    splitFaceInPhoto($this->enrollment, $this->person, '172');
    splitFaceInPhoto($this->enrollment, $this->person, '172');
    $stranger = splitFaceInPhoto($this->enrollment, $this->person);
    app(IdentifyBibsByFace::class)->handle($this->event);

    expect($stranger->photo->bibDetections()->where('bib_number', '172')->sole()->source)->toBe(BibDetectionSource::Face);

    $this->actingAs($this->organizer);
    ($this->split)([$stranger])->assertSessionHasNoErrors();

    $split = FacePerson::query()->where('split_from_id', $this->person->id)->sole();

    expect($stranger->photo->bibDetections()->exists())->toBeFalse()
        ->and($this->person->refresh()->bib_number)->toBe('172')
        ->and($split->refresh()->bib_number)->toBeNull();

    $this->delete(route('organizer.events.bibs.people.split.destroy', [$this->event, $split]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.bibs.people.show', [$this->event, $this->person]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Las caras volvieron a esta persona. Sus fotos se actualizan en un par de minutos.']);

    expect(FacePerson::query()->find($split->id))->toBeNull()
        ->and($stranger->refresh()->face_person_id)->toBe($this->person->id)
        ->and($stranger->photo->bibDetections()->sole()->bib_number)->toBe('172');
});

test('it does not split faces of another person nor every face of the person', function () {
    $own = splitFaceInPhoto($this->enrollment, $this->person);
    $foreign = splitFaceInPhoto($this->enrollment, FacePerson::factory()->for($this->event)->create());

    $this->actingAs($this->organizer);
    ($this->split)([$foreign])
        ->assertSessionHasErrors(['faces' => 'Algunas de estas caras ya no son de esta persona. Recarga la página.']);
    ($this->split)([$own])
        ->assertSessionHasErrors(['faces' => 'Deja al menos una cara en esta persona. Si todas son de la misma persona, no hay que separar: asígnale su dorsal.']);
    ($this->split)([])
        ->assertSessionHasErrors(['faces' => 'Elige las caras que no son de esta persona.']);

    expect(FacePerson::query()->whereNotNull('split_from_id')->exists())->toBeFalse()
        ->and($own->refresh()->face_person_id)->toBe($this->person->id);
});

test('it does not split the faces of an event that deleted them', function () {
    $face = splitFaceInPhoto($this->enrollment, $this->person);
    splitFaceInPhoto($this->enrollment, $this->person);
    $this->event->forceFill(['faces_deleted_at' => now()])->save();

    $this->actingAs($this->organizer);
    ($this->split)([$face])
        ->assertSessionHasErrors(['faces' => __('The faces of this person were deleted.')]);

    expect($face->refresh()->face_person_id)->toBe($this->person->id);
});

test('a split person that someone bought is not joined back, and the ones split from it go to the origin when joined', function () {
    Queue::fake();
    splitFaceInPhoto($this->enrollment, $this->person);
    $split = FacePerson::factory()->for($this->event)->create(['split_from_id' => $this->person->id]);
    splitFaceInPhoto($this->enrollment, $split);
    $grandchild = FacePerson::factory()->for($this->event)->create(['split_from_id' => $split->id]);
    splitFaceInPhoto($this->enrollment, $grandchild);

    $order = Order::factory()->for($this->event)->create();
    $item = $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $split->id, 'price' => 30000]);

    $this->actingAs($this->organizer);
    $this->delete(route('organizer.events.bibs.people.split.destroy', [$this->event, $split]))
        ->assertSessionHasErrors(['join' => 'Alguien ya compró el paquete de esta persona: ya no se puede volver a unir.']);

    $item->delete();

    $this->delete(route('organizer.events.bibs.people.split.destroy', [$this->event, $split]))
        ->assertSessionHasNoErrors();

    expect($grandchild->refresh()->split_from_id)->toBe($this->person->id);

    // La persona de origen no se une con nadie.
    $this->delete(route('organizer.events.bibs.people.split.destroy', [$this->event, $this->person]))
        ->assertSessionHasErrors(['join' => 'Esta persona ya no se puede volver a unir.']);
});

test('the admin splits faces in any event', function () {
    Queue::fake();
    splitFaceInPhoto($this->enrollment, $this->person);
    $face = splitFaceInPhoto($this->enrollment, $this->person);
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)
        ->post(route('admin.events.bibs.people.split.store', [$this->event, $this->person]), ['faces' => [$face->id]])
        ->assertSessionHasNoErrors();

    expect($face->refresh()->person?->split_by)->toBe($admin->id);
});

test('the bib is assigned from the page of the person, and the bib read on the face of another person stops making a face of the bib', function () {
    // Como el 171: el número quedó sobre la cara de otra persona en fotos de grupo.
    $runner = FacePerson::factory()->for($this->event)->create();
    $own = splitFaceInPhoto($this->enrollment, $runner, '171');
    splitFaceInPhoto($this->enrollment, $this->person, '171');
    splitFaceInPhoto($this->enrollment, $this->person, '171');
    $page = route('organizer.events.bibs.people.show', [$this->event, $runner]);

    $this->actingAs($this->organizer)
        ->from($page)
        ->post(route('organizer.events.bibs.people.store', [$this->event, $runner]), ['bib_number' => '171'])
        ->assertSessionHasNoErrors()
        ->assertRedirect($page);

    $this->get($page)
        ->assertInertia(fn (Assert $page) => $page
            ->where('person.bib', '171')
            ->where('person.assigned', true));

    $this->get(route('events.results', [$this->event, 'dorsal' => '171']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('faces', 1)
            ->where('faces.0.face', $own->id));

    $this->delete(route('organizer.events.bibs.people.destroy', [$this->event, $runner]))
        ->assertSessionHasNoErrors();

    expect($runner->refresh()->assigned_bib_number)->toBeNull();
});

test('joining people of the same runner leaves one with all their faces, the one with more faces', function () {
    // Como el 660: separada de la 679 en dos veces, quedó como dos personas.
    Queue::fake();
    $origin = FacePerson::factory()->for($this->event)->create();
    $big = FacePerson::factory()->for($this->event)->create(['split_from_id' => $origin->id]);
    $faces = collect([
        splitFaceInPhoto($this->enrollment, $big, '660'),
        splitFaceInPhoto($this->enrollment, $big, '660'),
    ]);
    $small = FacePerson::factory()->for($this->event)->create(['split_from_id' => $origin->id, 'assigned_bib_number' => '660']);
    $faces->push(splitFaceInPhoto($this->enrollment, $small, '660'));
    $child = FacePerson::factory()->for($this->event)->create(['split_from_id' => $small->id]);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.people.merge', $this->event), ['people' => [$small->id, $big->id]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.bibs.people.show', [$this->event, $big]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => '2 personas quedaron como una sola. Sus fotos se actualizan en un par de minutos.']);

    expect(FacePerson::query()->find($small->id))->toBeNull()
        ->and($faces->map(fn (FaceDetection $face): ?int => $face->refresh()->face_person_id)->unique()->all())->toBe([$big->id])
        ->and($big->refresh()->assigned_bib_number)->toBe('660')
        ->and($big->split_from_id)->toBe($origin->id)
        ->and($child->refresh()->split_from_id)->toBe($big->id);
    Queue::assertPushed(IdentifyBibsByFaceJob::class);
});

test('the person someone bought is the one that stays, and two bought ones are not joined', function () {
    Queue::fake();
    $bought = FacePerson::factory()->for($this->event)->create();
    splitFaceInPhoto($this->enrollment, $bought);
    $big = FacePerson::factory()->for($this->event)->create();
    splitFaceInPhoto($this->enrollment, $big);
    splitFaceInPhoto($this->enrollment, $big);
    $order = Order::factory()->for($this->event)->create();
    $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $bought->id, 'price' => 30000]);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.people.merge', $this->event), ['people' => [$big->id, $bought->id]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('organizer.events.bibs.people.show', [$this->event, $bought]));

    expect(FacePerson::query()->find($big->id))->toBeNull()
        ->and($bought->faceDetections()->count())->toBe(3);

    $other = FacePerson::factory()->for($this->event)->create();
    splitFaceInPhoto($this->enrollment, $other);
    $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $other->id, 'price' => 30000]);

    $this->post(route('organizer.events.bibs.people.merge', $this->event), ['people' => [$bought->id, $other->id]])
        ->assertSessionHasErrors(['people' => 'Más de una de estas personas ya se compró en paquete: no se pueden unir.']);
});

test('people with different bibs assigned by hand, of another event or just one are not joined', function () {
    $first = FacePerson::factory()->for($this->event)->create(['assigned_bib_number' => '660']);
    splitFaceInPhoto($this->enrollment, $first);
    $second = FacePerson::factory()->for($this->event)->create(['assigned_bib_number' => '679']);
    splitFaceInPhoto($this->enrollment, $second);
    $foreign = FacePerson::factory()->create();

    $this->actingAs($this->organizer);
    $merge = fn (array $people) => $this->post(route('organizer.events.bibs.people.merge', $this->event), ['people' => $people]);

    $merge([$first->id, $second->id])
        ->assertSessionHasErrors(['people' => 'Estas personas tienen dorsales asignados a mano distintos: quita uno primero.']);
    $merge([$first->id, $foreign->id])
        ->assertSessionHasErrors(['people' => 'Elige al menos dos personas de este evento.']);
    $merge([$first->id])
        ->assertSessionHasErrors(['people' => 'Elige al menos dos personas de este evento.']);

    expect(FacePerson::query()->whereKey([$first->id, $second->id, $foreign->id])->count())->toBe(3);

    $this->actingAs(User::factory()->create()->assignRole(Role::Organizer))
        ->post(route('organizer.events.bibs.people.merge', $this->event), ['people' => [$first->id, $second->id]])
        ->assertForbidden();
});
