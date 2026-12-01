<?php

use App\Enums\BibDetectionSource;
use App\Enums\OrderItemType;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(Media::diskName());

    $this->enrollment = EventPhotographer::factory()->for(Event::factory()->published())->create();
    $this->event = $this->enrollment->event;
    $this->organizer = $this->event->organizer;
});

/**
 * Una foto de cada apartado, más una que todavía no está lista.
 *
 * @return array<string, Photo>
 */
function bibReviewPhotos(EventPhotographer $enrollment): array
{
    $photo = fn (string $takenAt): Photo => Photo::factory()->uploadedBy($enrollment)->ready()->create(['taken_at' => $takenAt]);

    $photos = [
        'suggested' => $photo('2026-11-15 08:10:00'),
        // Dos competidores: el OCR leyó bien a uno y dudó con el otro.
        'mixed' => $photo('2026-11-15 08:15:00'),
        'unread' => $photo('2026-11-15 08:05:00'),
        'rejected' => $photo('2026-11-15 08:20:00'),
        'identified' => $photo('2026-11-15 08:00:00'),
        'withoutBib' => $photo('2026-11-15 08:30:00'),
        'processing' => Photo::factory()->uploadedBy($enrollment)->processed()->create(),
    ];

    BibDetection::factory()->for($photos['suggested'])->suggested()->create(['bib_number' => '128']);
    BibDetection::factory()->for($photos['suggested'])->rejected()->create(['bib_number' => '7']);
    BibDetection::factory()->for($photos['mixed'])->create(['bib_number' => '617']);
    BibDetection::factory()->for($photos['mixed'])->suggested()->create(['bib_number' => '575']);
    BibDetection::factory()->for($photos['rejected'])->rejected()->create();
    BibDetection::factory()->for($photos['identified'])->create();
    $photos['withoutBib']->forceFill(['bibs_reviewed_at' => now()])->save();

    return $photos;
}

test('the organizer opens the photos with suggestions first', function () {
    $photos = bibReviewPhotos($this->enrollment);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/bibs')
            ->where('event.id', $this->event->id)
            ->where('filter', 'suggested')
            ->where('counts', ['sold-bibs' => 0, 'suggested' => 2, 'face-suggested' => 0, 'unsuggested' => 2, 'without-bib' => 1, 'all' => 6, 'assigned' => 0])
            ->has('photos', 2)
            ->where('photos.0.id', $photos['suggested']->id)
            ->where('photos.0.name', $photos['suggested']->original_name)
            ->where('photos.0.withoutBib', false)
            // Primero lo que hay que resolver.
            ->where('photos.0.bibs.0.number', '128')
            ->where('photos.0.bibs.0.status', 'suggested')
            ->where('photos.0.bibs.0.confidence', 7100)
            ->where('photos.0.bibs.1.number', '7')
            ->where('photos.0.bibs.1.status', 'rejected')
            ->where('photos.0.thumbUrl', fn (string $url) => str_ends_with($url, '-thumb.webp'))
            // La versión para OCR, con enlace temporal: nunca el original.
            ->where('photos.0.zoomUrl', fn (string $url) => str_contains($url, '/ocr/') && str_contains($url, 'expiration='))
            // También la foto ya identificada que tiene a otro competidor por confirmar.
            ->where('photos.1.id', $photos['mixed']->id)
            ->where('photos.1.bibs.0.number', '575')
            ->where('photos.1.bibs.1.number', '617')
            ->where('photos.1.bibs.1.status', 'confirmed')
            ->where('pagination.total', 2)
            ->where('rulesMissing', false));
});

test('each section lists its photos in the order they were taken', function (string $filter, array $expected) {
    $photos = bibReviewPhotos($this->enrollment);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => $filter]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', $filter)
            ->where('photos', fn ($list) => collect($list)->pluck('id')->all() === array_map(fn (string $key) => $photos[$key]->id, $expected)));
})->with([
    'without suggestions' => ['unsuggested', ['unread', 'rejected']],
    'without a visible bib' => ['without-bib', ['withoutBib']],
    'all the ready photos' => ['all', ['identified', 'unread', 'suggested', 'mixed', 'rejected', 'withoutBib']],
]);

/**
 * Una orden del evento con paquetes de esos dorsales.
 *
 * @param  list<string>  $bibs
 */
function bibPackageOrder(Event $event, array $bibs, bool $paid = true): Order
{
    $order = ($paid ? Order::factory()->paid() : Order::factory())->for($event)->create();

    foreach ($bibs as $bib) {
        $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => $bib, 'price' => 45000]);
    }

    return $order;
}

test('with sold bibs to confirm it opens their photos first, one buyer after another', function () {
    $photos = bibReviewPhotos($this->enrollment);
    $early = Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['taken_at' => '2026-11-15 07:00:00']);
    BibDetection::factory()->for($early)->suggested()->create(['bib_number' => '1000']);
    // Ya confirmado: no queda nada que resolver aunque el dorsal se haya vendido.
    BibDetection::factory()->for($photos['identified'])->create(['bib_number' => '575']);

    bibPackageOrder($this->event, ['575', '1000']);
    // Sin pagar, o de otro evento: no cuentan.
    bibPackageOrder($this->event, ['128'], paid: false);
    bibPackageOrder(Event::factory()->published()->create(), ['128']);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'sold-bibs')
            ->where('counts', ['sold-bibs' => 2, 'suggested' => 3, 'face-suggested' => 0, 'unsuggested' => 2, 'without-bib' => 1, 'all' => 7, 'assigned' => 0])
            // Por dorsal (575 antes que 1000), no por la hora de la foto.
            ->where('photos', fn ($list) => collect($list)->pluck('id')->all() === [$photos['mixed']->id, $early->id])
            ->where('photos.0.bibs.0.number', '575')
            ->where('photos.0.bibs.0.sold', true)
            ->where('photos.0.bibs.1.number', '617')
            ->where('photos.0.bibs.1.sold', false));
});

test('the suggestions of a bib sold only in an unpaid order stay with the others', function () {
    $photos = bibReviewPhotos($this->enrollment);
    bibPackageOrder($this->event, ['128'], paid: false);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'suggested']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('counts.sold-bibs', 0)
            ->where('photos.0.id', $photos['suggested']->id)
            ->where('photos.0.bibs.0.sold', false));
});

test('without suggestions to resolve it opens the photos without them', function () {
    Photo::factory()->uploadedBy($this->enrollment)->ready()->create();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'nope']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'unsuggested')
            ->has('photos', 1));
});

test('the photos come in pages', function () {
    Photo::factory()->count(30)->uploadedBy($this->enrollment)->ready()->create();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'unsuggested', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 6)
            ->where('pagination.currentPage', 2)
            ->where('pagination.lastPage', 2)
            ->where('pagination.nextUrl', null)
            ->where('pagination.prevUrl', fn (string $url) => str_contains($url, 'filter=unsuggested') && str_contains($url, 'page=1')));
});

test('other organizers and photographers cannot open the page', function () {
    $this->actingAs(User::factory()->create()->assignRole(Role::Athlete, Role::Organizer))
        ->get(route('organizer.events.bibs.index', $this->event))
        ->assertForbidden();

    $this->actingAs($this->enrollment->photographer)
        ->get(route('organizer.events.bibs.index', $this->event))
        ->assertForbidden();
});

test('a draft has no bibs to identify', function () {
    $draft = Event::factory()->withRules()->create(['organizer_id' => $this->organizer->id]);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', $draft))
        ->assertNotFound();
});

test('the admin sees the events with the most pending photos first', function () {
    bibReviewPhotos($this->enrollment);

    $busier = EventPhotographer::factory()->for(Event::factory()->published())->create();
    Photo::factory()->count(5)->uploadedBy($busier)->ready()->create();

    // Sin fotos listas no hay nada que identificar.
    EventPhotographer::factory()->for(Event::factory()->published())->create();

    $admin = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);

    $this->actingAs($admin)
        ->get(route('admin.bibs.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bibs/index')
            ->has('events', 2)
            ->where('events.0.id', $busier->event_id)
            ->where('events.0.pendingCount', 5)
            ->where('events.1.id', $this->event->id)
            ->where('events.1.pendingCount', 4)
            ->where('events.1.readyCount', 6)
            ->where('events.1.organizer', $this->organizer->organizerProfile->organization_name ?? $this->organizer->name));
});

test('the admin opens the photos of any event', function () {
    bibReviewPhotos($this->enrollment);
    $admin = User::factory()->create()->assignRole(Role::Athlete, Role::Admin);

    $this->actingAs($admin)
        ->get(route('admin.events.bibs.index', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bibs/show')
            ->where('event.id', $this->event->id)
            ->where('filter', 'suggested')
            ->has('photos', 2));
});

test('only admins see the admin pages', function () {
    $this->actingAs($this->organizer)
        ->get(route('admin.bibs.index'))
        ->assertForbidden();

    $this->actingAs($this->organizer)
        ->get(route('admin.events.bibs.index', $this->event))
        ->assertForbidden();
});

test('the pending photos of an event do not count other events or photos still processing', function () {
    bibReviewPhotos($this->enrollment);
    Photo::factory()->ready()->create();
    Photo::factory()->uploadedBy($this->enrollment)->ready()->create()->forceFill(['status' => PhotoStatus::Hidden])->save();

    expect($this->event->photos()->pendingBibReview()->count())->toBe(4)
        // Para el competidor, la foto con un dorsal confirmado ya está identificada.
        ->and($this->event->photos()->unidentified()->count())->toBe(4);
});

test('the bibs suggested by a face go apart from the doubtful readings (1.36)', function () {
    $byFace = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($byFace)->suggested()->create(['bib_number' => '6', 'source' => BibDetectionSource::Face]);
    // Una lectura dudosa del OCR manda: la foto sigue en «Con sugerencia».
    $both = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($both)->suggested()->create(['bib_number' => '6', 'source' => BibDetectionSource::Face]);
    BibDetection::factory()->for($both)->suggested()->create(['bib_number' => '9']);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'face-suggested']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'face-suggested')
            ->where('counts.suggested', 1)
            ->where('counts.face-suggested', 1)
            ->has('photos', 1)
            ->where('photos.0.id', $byFace->id));
});
