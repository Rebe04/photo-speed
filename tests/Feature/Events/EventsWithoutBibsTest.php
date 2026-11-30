<?php

use App\Actions\Faces\IdentifyBibsByFace;
use App\Console\Commands\RequeueStuckPhotos;
use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Jobs\DetectBibsJob;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Jobs\IndexFacesJob;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Models\Sport;
use App\Models\User;
use App\Support\Media;
use Aws\Rekognition\RekognitionClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeRekognition;

/*
 * Eventos sin dorsales (tarea 1.23, §4.1, §12 decisión 24): no se leen ni se
 * buscan dorsales; el competidor encuentra sus fotos con un selfie.
 */

/**
 * Datos del formulario del evento, como los manda la página.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function noBibsEventForm(array $overrides = []): array
{
    return [
        'name' => 'Festival de Verano',
        'sport_id' => Sport::query()->where('slug', 'running')->value('id'),
        'event_date' => '2026-11-15',
        'start_time' => '07:00',
        'city' => 'Villavicencio, Meta',
        'venue' => 'Parque Los Fundadores',
        ...$overrides,
    ];
}

/**
 * Foto en `processed` de un evento sin dorsales, con su versión para OCR en
 * el disco, como la deja ProcessPhotoJob.
 */
function noBibsProcessedPhoto(?EventPhotographer $enrollment = null): Photo
{
    $enrollment ??= EventPhotographer::factory()->for(Event::factory()->published()->withoutBibs())->create();
    $photo = Photo::factory()->uploadedBy($enrollment)->processed()->create();
    Media::disk()->put((string) $photo->ocr_path, 'ocr-bytes');

    return $photo;
}

function noBibsOrganizer(): User
{
    return User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
}

beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->rekognition = FakeRekognition::bind();
});

describe('the flag', function () {
    test('existing events use bibs: the column defaults to true', function () {
        $event = Event::factory()->create();
        $attributes = collect($event->getAttributes())->except(['id', 'uses_bibs'])->all();
        $attributes['slug'] .= '-copia';

        $id = DB::table('events')->insertGetId($attributes);

        expect(DB::table('events')->where('id', $id)->value('uses_bibs'))->toBeTrue()
            ->and((new Event)->uses_bibs)->toBeTrue();
    });

    test('a new event uses bibs unless the organizer unticks the box', function (array $field, bool $usesBibs) {
        $this->travelTo(now()->setDate(2026, 10, 7));
        $organizer = noBibsOrganizer();

        $this->actingAs($organizer)
            ->post(route('organizer.events.store'), noBibsEventForm($field))
            ->assertSessionHasNoErrors();

        expect($organizer->events()->sole()->uses_bibs)->toBe($usesBibs);
    })->with([
        'ticked' => [['uses_bibs' => 'on'], true],
        'unticked' => [[], false],
    ]);

    test('the organizer can change it at any time, also after publishing', function () {
        $this->travelTo(now()->setDate(2026, 10, 7));
        $organizer = noBibsOrganizer();
        $event = Event::factory()->for($organizer, 'organizer')->published()->create(['event_date' => '2026-11-15']);

        $this->actingAs($organizer)
            ->put(route('organizer.events.update', $event), noBibsEventForm())
            ->assertSessionHasNoErrors();

        expect($event->refresh()->uses_bibs)->toBeFalse();

        $this->actingAs($organizer)
            ->get(route('organizer.events.edit', $event))
            ->assertInertia(fn (Assert $page) => $page
                ->component('organizer/events/edit')
                ->where('event.usesBibs', false));

        $this->actingAs($organizer)
            ->put(route('organizer.events.update', $event), noBibsEventForm(['uses_bibs' => 'on']))
            ->assertSessionHasNoErrors();

        expect($event->refresh()->uses_bibs)->toBeTrue();
    });

    test('only the organizer of the event changes it', function () {
        $this->travelTo(now()->setDate(2026, 10, 7));
        $event = Event::factory()->published()->create(['event_date' => '2026-11-15']);

        $this->actingAs(noBibsOrganizer())
            ->put(route('organizer.events.update', $event), noBibsEventForm())
            ->assertForbidden();

        expect($event->refresh()->uses_bibs)->toBeTrue();
    });
});

describe('the pipeline', function () {
    test('without bibs the photo becomes ready without calling Rekognition and goes on to its faces', function () {
        Queue::fake([IndexFacesJob::class]);
        $photo = noBibsProcessedPhoto();

        DetectBibsJob::dispatchSync($photo);
        $photo->refresh();

        expect($photo->status)->toBe(PhotoStatus::Ready)
            ->and($photo->bibDetections()->count())->toBe(0)
            ->and($this->rekognition->commands)->toBe([])
            ->and($photo->event->refresh()->status)->toBe(EventStatus::Selling);

        Queue::assertPushedOn('images', IndexFacesJob::class, fn (IndexFacesJob $job): bool => $job->photo->is($photo));
    });

    test('without bibs the faces are indexed as always, with no DetectText', function () {
        Queue::fake([IdentifyBibsByFaceJob::class]);
        $photo = noBibsProcessedPhoto();
        $this->rekognition->indexes([FakeRekognition::face('00000000-0000-4000-8000-000000000001')])->finds();

        // IndexFacesJob corre en la cola `sync` de los tests.
        DetectBibsJob::dispatchSync($photo);
        $photo->refresh();

        expect($photo->status)->toBe(PhotoStatus::Ready)
            ->and($photo->faces_indexed_at)->not->toBeNull()
            ->and($photo->faceDetections()->count())->toBe(1)
            ->and($photo->faceDetections()->sole()->face_person_id)->not->toBeNull()
            ->and($this->rekognition->commandNames())->toBe(['IndexFaces', 'SearchFaces']);

        Queue::assertPushed(IdentifyBibsByFaceJob::class);
    });

    test('a photo stuck in processed is rescued and becomes ready without reading bibs', function () {
        Queue::fake();
        $photo = noBibsProcessedPhoto();
        $photo->forceFill(['updated_at' => now()->subMinutes(RequeueStuckPhotos::STUCK_AFTER_MINUTES)])->saveQuietly();

        $this->artisan('photos:requeue-stuck')->assertSuccessful();

        Queue::assertPushed(DetectBibsJob::class, function (DetectBibsJob $job): bool {
            $job->handle(app(RekognitionClient::class));

            return true;
        });

        expect($photo->refresh()->status)->toBe(PhotoStatus::Ready)
            ->and($this->rekognition->commands)->toBe([]);

        Queue::assertPushed(IndexFacesJob::class);
    });

    test('an event that goes back to bibs reads them again in the next photos', function () {
        Queue::fake([IndexFacesJob::class]);
        $photo = noBibsProcessedPhoto();
        $photo->event->update(['uses_bibs' => true]);
        $this->rekognition->detects([FakeRekognition::word('1234')]);

        DetectBibsJob::dispatchSync($photo);

        expect($photo->refresh()->bibDetections()->sole()->bib_number)->toBe('1234')
            ->and($this->rekognition->commandNames())->toBe(['DetectText']);
    });

    test('the identification by face is harmless without bibs: the person keeps no bib', function () {
        $enrollment = EventPhotographer::factory()->for(Event::factory()->published()->withoutBibs())->create();
        $person = FacePerson::factory()->for($enrollment->event)->create();

        foreach (range(1, 3) as $n) {
            $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
            FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id]);
        }

        expect(app(IdentifyBibsByFace::class)->handle($enrollment->event))->toBeTrue()
            ->and(BibDetection::query()->count())->toBe(0)
            ->and($person->refresh()->bib_number)->toBeNull()
            ->and($enrollment->event->refresh()->bibs_identified_at)->not->toBeNull();
    });
});

describe('the public pages', function () {
    beforeEach(function () {
        $this->event = Event::factory()->published()->withoutBibs()->create(['status' => EventStatus::Selling]);
        $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
    });

    test('the event page says it has no bibs and counts all its photos as browsable', function () {
        $read = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
        // Un dorsal de antes de quitarlos.
        BibDetection::factory()->for($read)->create(['bib_number' => '612']);
        Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
        Photo::factory()->uploadedBy($this->enrollment)->processed()->create();

        $this->get(route('events.show', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/events/show')
                ->where('event.usesBibs', false)
                ->where('event.photoCount', 2)
                ->where('event.unidentifiedCount', 2)
                ->where('event.selfieSearch', true));
    });

    test('a bib event keeps its bib search and its unidentified count', function () {
        $bibEvent = Event::factory()->published()->create(['status' => EventStatus::Selling]);
        $enrollment = EventPhotographer::factory()->for($bibEvent)->create();
        $read = Photo::factory()->uploadedBy($enrollment)->ready()->create();
        BibDetection::factory()->for($read)->create(['bib_number' => '612']);
        Photo::factory()->uploadedBy($enrollment)->ready()->create();

        $this->get(route('events.show', $bibEvent))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.usesBibs', true)
                ->where('event.photoCount', 2)
                ->where('event.unidentifiedCount', 1));

        $this->get(route('events.results', [$bibEvent, 'dorsal' => '612']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/events/results')
                ->has('photos', 1));
    });

    test('the all-photos page lists every ready photo of the event, with or without bibs', function () {
        $first = Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['taken_at' => '2026-11-15 08:00:00']);
        BibDetection::factory()->for($first)->create(['bib_number' => '612']);
        $second = Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['taken_at' => '2026-11-15 08:05:00']);
        Photo::factory()->uploadedBy($this->enrollment)->processed()->create();
        Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['status' => PhotoStatus::Hidden]);

        $this->get(route('events.unidentified', $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('public/events/unidentified')
                ->where('event.usesBibs', false)
                ->has('photos', 2)
                ->where('photos.0.id', $first->id)
                ->where('photos.1.id', $second->id)
                ->where('pagination.total', 2));
    });

    test('the bib search goes back to the event page', function () {
        $read = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
        BibDetection::factory()->for($read)->create(['bib_number' => '612']);

        $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
            ->assertRedirect(route('events.show', $this->event));
    });
});

describe('the bib panels', function () {
    beforeEach(function () {
        $this->enrollment = EventPhotographer::factory()->for(Event::factory()->published()->withoutBibs())->create();
        $this->event = $this->enrollment->event;
        $this->photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
        $this->admin = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);
    });

    test('the organizer has no bib review in an event without bibs', function () {
        $this->actingAs($this->event->organizer)
            ->get(route('organizer.events.bibs.index', $this->event))
            ->assertNotFound();

        $this->actingAs($this->event->organizer)
            ->post(route('organizer.events.bibs.without-bib.store', [$this->event, $this->photo]))
            ->assertNotFound();

        expect($this->photo->refresh()->bibs_reviewed_at)->toBeNull();
    });

    test('the organizer cannot add a bib in an event without bibs', function () {
        $this->actingAs($this->event->organizer)
            ->post(route('organizer.events.bibs.store', [$this->event, $this->photo]), ['bib_number' => '612'])
            ->assertForbidden();

        expect($this->photo->bibDetections()->count())->toBe(0);
    });

    test('the admin does not list nor open an event without bibs', function () {
        $bibEnrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
        Photo::factory()->uploadedBy($bibEnrollment)->ready()->create();

        $this->actingAs($this->admin)
            ->get(route('admin.bibs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('events', 1)
                ->where('events.0.id', $bibEnrollment->event_id));

        $this->actingAs($this->admin)
            ->get(route('admin.events.bibs.index', $this->event))
            ->assertNotFound();
    });

    test('the event tabs know the event has no bibs', function (string $route) {
        $this->actingAs($this->event->organizer)
            ->get(route($route, $this->event))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('event.usesBibs', false));
    })->with([
        'details' => ['organizer.events.edit'],
        'rules' => ['organizer.events.rules.edit'],
        'photographers' => ['organizer.events.photographers.index'],
        'sales' => ['organizer.events.sales.index'],
    ]);

    test('saving the rules keeps the stored bib range, hidden in the form', function () {
        $this->travelTo(now()->setDate(2026, 10, 7));
        $event = Event::factory()->withoutBibs()->withRules(['bib_min' => 1, 'bib_max' => 3000, 'bib_digits' => 4])
            ->create(['event_date' => '2026-11-15']);
        $form = [
            'photo_price' => '12000',
            'package_price' => '45000',
            'organizer_fee_bps' => '500',
            'enrollment_mode' => 'open',
            'upload_deadline' => '2026-11-18',
            'watermark_text' => 'Festival',
        ];

        $this->actingAs($event->organizer)
            ->put(route('organizer.events.rules.update', $event), $form)
            ->assertSessionHasNoErrors();

        $rules = $event->rules()->sole();

        expect($rules->bib_min)->toBe(1)
            ->and($rules->bib_max)->toBe(3000)
            ->and($rules->bib_digits)->toBe(4)
            ->and($rules->watermark_text)->toBe('Festival');

        // Con dorsales el rango sigue el formulario.
        $event->update(['uses_bibs' => true]);

        $this->actingAs($event->organizer)
            ->put(route('organizer.events.rules.update', $event), $form)
            ->assertSessionHasNoErrors();

        expect($event->rules()->sole()->bib_min)->toBeNull();
    });
});

describe('my photos', function () {
    test('the photographer sees the ready photos as ready, not unidentified', function () {
        $enrollment = EventPhotographer::factory()->for(Event::factory()->published()->withoutBibs())->create();
        Photo::factory()->uploadedBy($enrollment)->ready()->create();

        $this->actingAs($enrollment->photographer)
            ->get(route('photographer.photos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('photographer/photos/index')
                ->where('event.usesBibs', false)
                ->has('photos', 1)
                ->where('photos.0.state', 'ready'));
    });

    test('in a bib event a ready photo without bib is still unidentified', function () {
        $enrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
        Photo::factory()->uploadedBy($enrollment)->ready()->create();

        $this->actingAs($enrollment->photographer)
            ->get(route('photographer.photos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('event.usesBibs', true)
                ->where('photos.0.state', 'unidentified'));
    });
});
