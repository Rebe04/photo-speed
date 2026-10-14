<?php

use App\Enums\EnrollmentStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * «Mis fotos» (tarea 1.17b): el fotógrafo ve las fotos que subió a cada
 * evento, solo las suyas y solo para verlas. Los dorsales los identifican
 * el organizador y el admin (§12, decisión 16).
 */

/**
 * @param  array<string, mixed>  $attributes
 */
function myPhoto(EventPhotographer $enrollment, ?string $bib = null, array $attributes = []): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create($attributes);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
    }

    return $photo;
}

beforeEach(function () {
    Storage::fake(Media::diskName());

    $this->enrollment = EventPhotographer::factory()
        ->for(Event::factory()->published()->state(['event_date' => now()->subDays(3)->toDateString()]))
        ->create();
    $this->event = $this->enrollment->event;
    $this->photographer = $this->enrollment->photographer;
});

test('the photographer sees only their own photos of the event, with confirmed bibs', function () {
    $identified = myPhoto($this->enrollment, '128');
    BibDetection::factory()->for($identified)->suggested()->create(['bib_number' => '77']);
    BibDetection::factory()->for($identified)->rejected()->create(['bib_number' => '99']);
    $unidentified = myPhoto($this->enrollment);

    $other = EventPhotographer::factory()->for($this->event)->create();
    myPhoto($other, '128');

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/photos/index')
            ->where('event.id', $this->event->id)
            ->where('filter', 'all')
            ->where('bib', null)
            ->has('photos', 2)
            ->where('photos.0.id', $identified->id)
            ->where('photos.0.state', 'identified')
            ->has('photos.0.bibs', 1)
            ->where('photos.0.bibs.0.number', '128')
            ->has('photos.0.thumb.src')
            ->where('photos.0.zoomUrl', fn (string $url) => str_contains($url, '/ocr/') && str_contains($url, 'expiration='))
            ->where('photos.1.id', $unidentified->id)
            ->where('photos.1.state', 'unidentified')
            ->has('photos.1.bibs', 0)
            // Ni ventas ni compradores (§12, decisión 22).
            ->missing('photos.0.times')
            ->missing('photos.0.buyer'));
});

test('the summary counts each section and the duplicates apart', function () {
    myPhoto($this->enrollment, '10');
    myPhoto($this->enrollment, '11');
    myPhoto($this->enrollment);
    Photo::factory()->uploadedBy($this->enrollment)->create();
    Photo::factory()->uploadedBy($this->enrollment)->processed()->create();
    Photo::factory()->uploadedBy($this->enrollment)->create(['status' => PhotoStatus::Failed]);
    Photo::factory()->uploadedBy($this->enrollment)->create(['status' => PhotoStatus::Duplicate]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts', [
                'all' => 6,
                'identified' => 2,
                'unidentified' => 1,
                'processing' => 2,
                'failed' => 1,
            ])
            ->where('duplicates', 1)
            ->has('photos', 6));
});

test('each section shows its photos', function (string $filter, string $state, int $count) {
    myPhoto($this->enrollment, '10');
    myPhoto($this->enrollment);
    myPhoto($this->enrollment);
    Photo::factory()->uploadedBy($this->enrollment)->processed()->create();
    Photo::factory()->uploadedBy($this->enrollment)->create(['status' => PhotoStatus::Failed]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index', ['filter' => $filter]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', $filter)
            ->has('photos', $count)
            ->where('photos', fn ($photos) => collect($photos)->every(fn (array $photo) => $photo['state'] === $state)));
})->with([
    'identified' => ['identified', 'identified', 1],
    'unidentified' => ['unidentified', 'unidentified', 2],
    'processing' => ['processing', 'processing', 1],
    'failed' => ['failed', 'failed', 1],
]);

test('photos still in the pipeline or failed have no enlarged version', function () {
    Photo::factory()->uploadedBy($this->enrollment)->create();
    Photo::factory()->uploadedBy($this->enrollment)->processed()->create(['status' => PhotoStatus::Failed]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 2)
            ->where('photos.0.thumb', null)
            ->where('photos.0.zoomUrl', null)
            ->where('photos.1.state', 'failed')
            ->where('photos.1.zoomUrl', null));
});

test('the bib search finds the photographer\'s photos with that confirmed bib', function () {
    $match = myPhoto($this->enrollment, '42');
    myPhoto($this->enrollment, '420');
    $suggested = myPhoto($this->enrollment);
    BibDetection::factory()->for($suggested)->suggested()->create(['bib_number' => '42']);
    myPhoto(EventPhotographer::factory()->for($this->event)->create(), '42');

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index', ['bib' => '0042', 'filter' => 'failed']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bib', '42')
            ->where('filter', 'all')
            ->has('photos', 1)
            ->where('photos.0.id', $match->id));
});

test('a bib that is not a number is ignored', function () {
    myPhoto($this->enrollment, '42');
    myPhoto($this->enrollment);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index', ['bib' => 'abc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bib', null)
            ->has('photos', 2));
});

test('a filter or bib sent as a list is ignored', function () {
    myPhoto($this->enrollment, '42');

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index').'?bib[]=42&filter[]=failed')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bib', null)
            ->where('filter', 'all')
            ->has('photos', 1));
});

test('hidden photos are left out of every section', function () {
    myPhoto($this->enrollment);
    Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['status' => PhotoStatus::Hidden]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.all', 1)
            ->has('photos', 1));
});

test('photos go in the order they were taken, without time last', function () {
    $late = myPhoto($this->enrollment, null, ['taken_at' => CarbonImmutable::parse('2026-10-05 08:30')]);
    $noTime = myPhoto($this->enrollment);
    $early = myPhoto($this->enrollment, null, ['taken_at' => CarbonImmutable::parse('2026-10-05 07:10')]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('photos.0.id', $early->id)
            ->where('photos.1.id', $late->id)
            ->where('photos.2.id', $noTime->id));
});

test('the photos are paginated', function () {
    Photo::factory()->count(50)->uploadedBy($this->enrollment)->ready()->create();

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 2)
            ->where('pagination.total', 50)
            ->where('pagination.currentPage', 2)
            ->where('pagination.lastPage', 2));
});

test('the events are those with their photos or approved enrollment, opening the latest with photos', function () {
    myPhoto($this->enrollment);

    // Aprobado en uno más reciente, sin fotos todavía.
    $upcoming = EventPhotographer::factory()
        ->by($this->photographer)
        ->for(Event::factory()->published()->state(['event_date' => now()->addWeek()->toDateString()]))
        ->create()
        ->event;

    // Pendiente en otro, y uno ajeno con fotos de otro fotógrafo.
    EventPhotographer::factory()->pending()->by($this->photographer)->create();
    $foreign = EventPhotographer::factory()->create();
    myPhoto($foreign);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('events', 2)
            ->where('events.0.id', $upcoming->id)
            ->where('events.1.id', $this->event->id)
            ->where('event.id', $this->event->id));

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index', ['event' => $upcoming->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.id', $upcoming->id)
            ->has('photos', 0)
            ->where('counts.all', 0));
});

test('another photographer\'s event in the query is ignored', function () {
    myPhoto($this->enrollment);
    $foreign = EventPhotographer::factory()->create();
    myPhoto($foreign);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index', ['event' => $foreign->event_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.id', $this->event->id)
            ->has('photos', 1));
});

test('a photographer who was later rejected still sees the photos they uploaded', function () {
    myPhoto($this->enrollment, '5');
    $this->enrollment->forceFill(['status' => EnrollmentStatus::Rejected])->save();

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.id', $this->event->id)
            ->where('event.uploadOpen', false)
            ->has('photos', 1));
});

test('the upload link shows only while the photographer can upload to the event', function () {
    // A mediodía: una hora antes de medianoche, el inicio caería el día anterior.
    $this->travelTo(now()->setTime(12, 0));
    $this->event->update(['event_date' => now()->toDateString(), 'start_time' => now()->subHour()->format('H:i:s')]);
    $this->event->rules->update(['upload_deadline' => now()->addDays(2)->toDateString()]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('event.uploadOpen', true));

    $this->event->rules->update(['upload_deadline' => now()->subDay()->toDateString()]);

    $this->actingAs($this->photographer)
        ->get(route('photographer.photos.index'))
        ->assertInertia(fn (Assert $page) => $page->where('event.uploadOpen', false));
});

test('without events the page says so', function () {
    $photographer = User::factory()->create()->assignRole(Role::Athlete, Role::Photographer);

    $this->actingAs($photographer)
        ->get(route('photographer.photos.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('events', [])
            ->where('event', null));
});

test('only photographers enter', function () {
    $athlete = User::factory()->create()->assignRole(Role::Athlete);

    $this->actingAs($athlete)->get(route('photographer.photos.index'))->assertForbidden();
    $this->actingAs($this->event->organizer)->get(route('photographer.photos.index'))->assertForbidden();

    auth()->logout();
    $this->get(route('photographer.photos.index'))->assertRedirect(route('login'));
});
