<?php

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\Role;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * El dorsal asignado a mano a una persona (tarea 1.35).
 */
function personFaceInPhoto(EventPhotographer $enrollment, FacePerson $person): FaceDetection
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();

    return FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id]);
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->enrollment = EventPhotographer::factory()
        ->for(Event::factory()->published(['bib_min' => 1, 'bib_max' => 999, 'bib_digits' => 3]))
        ->create();
    $this->event = $this->enrollment->event;
    $this->organizer = $this->event->organizer;
    $this->person = FacePerson::factory()->for($this->event)->create();
    $this->assign = fn (array $data = ['bib_number' => '005']) => $this->post(route('organizer.events.bibs.people.store', [$this->event, $this->person]), $data);
});

test('the organizer assigns a bib to a person and the identification by face runs again', function () {
    Queue::fake();

    $this->actingAs($this->organizer);
    ($this->assign)()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Dorsal 005 asignado a esta persona. Sus fotos se actualizan en un par de minutos.']);

    $this->person->refresh();

    expect($this->person->assigned_bib_number)->toBe('5')
        ->and($this->person->bib_assigned_by)->toBe($this->organizer->id)
        ->and($this->person->bib_assigned_at)->not->toBeNull();
    Queue::assertPushed(IdentifyBibsByFaceJob::class);
});

test('the assigned bib is confirmed in every photo of the person and leaves the faces of others', function () {
    $own = personFaceInPhoto($this->enrollment, $this->person);
    // Una lectura del 5 que quedó unida a otra persona.
    $other = FacePerson::factory()->for($this->event)->create();
    $otherFace = personFaceInPhoto($this->enrollment, $other);
    $wrong = BibDetection::factory()->for($otherFace->photo)->create(['bib_number' => '5', 'face_detection_id' => $otherFace->id, 'status' => BibDetectionStatus::Confirmed]);

    $this->actingAs($this->organizer);
    ($this->assign)()->assertSessionHasNoErrors();

    $given = $own->photo->bibDetections()->sole();

    expect($given->bib_number)->toBe('5')
        ->and($given->source)->toBe(BibDetectionSource::Face)
        ->and($given->status)->toBe(BibDetectionStatus::Confirmed)
        ->and($wrong->refresh()->status)->toBe(BibDetectionStatus::Rejected)
        ->and($this->person->refresh()->bib_number)->toBe('5');

    // Deshacer: la cara vuelve a decidir con lo leído.
    $this->delete(route('organizer.events.bibs.people.destroy', [$this->event, $this->person]))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Le quitamos el dorsal 005 a esta persona. Sus fotos se actualizan en un par de minutos.']);

    expect($this->person->refresh()->assigned_bib_number)->toBeNull()
        ->and($own->photo->bibDetections()->exists())->toBeFalse()
        ->and($wrong->refresh()->status)->toBe(BibDetectionStatus::Confirmed);
});

test('a bib out of the range or that is not a number is refused', function (string $bib, string $message) {
    $this->actingAs($this->organizer);

    ($this->assign)(['bib_number' => $bib])->assertSessionHasErrors(['bib_number' => $message]);

    expect($this->person->refresh()->assigned_bib_number)->toBeNull();
})->with([
    'out of the range' => ['1500', 'Los dorsales de este evento van del 001 al 999.'],
    'not a number' => ['A5', 'Escribe solo el número del dorsal.'],
]);

test('only the organizer of the event and the admin assign bibs', function () {
    $stranger = User::factory()->create()->assignRole(Role::Athlete, Role::Organizer);

    $this->actingAs($stranger);
    ($this->assign)()->assertForbidden();

    $admin = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);

    $this->actingAs($admin)
        ->post(route('admin.events.bibs.people.store', [$this->event, $this->person]), ['bib_number' => '5'])
        ->assertSessionHasNoErrors();

    expect($this->person->refresh()->assigned_bib_number)->toBe('5');
});

test('a person of another event is not found', function () {
    $foreign = FacePerson::factory()->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.bibs.people.store', [$this->event, $foreign]), ['bib_number' => '5'])
        ->assertNotFound();
});

test('the review shows the faces of each photo and the people with an assigned bib', function () {
    $face = personFaceInPhoto($this->enrollment, $this->person);
    personFaceInPhoto($this->enrollment, $this->person);
    $this->person->forceFill(['assigned_bib_number' => '5', 'bib_assigned_by' => $this->organizer->id, 'bib_assigned_at' => now()])->save();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'all']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.assigned', 1)
            ->where('photos.0.faces.0.id', $face->id)
            ->where('photos.0.faces.0.personId', $this->person->id)
            ->where('photos.0.faces.0.assignedBib', '5')
            ->where('photos.0.faces.0.photoCount', 2));

    $this->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'assigned']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'assigned')
            ->where('photos', [])
            ->has('assignments', 1)
            ->where('assignments.0.personId', $this->person->id)
            ->where('assignments.0.bib', '5')
            ->where('assignments.0.assignedBy', $this->organizer->name)
            ->where('assignments.0.photoCount', 2)
            ->where('assignments.0.face.imageUrl', fn (string $url) => str_contains($url, 'expiration=')));
});
