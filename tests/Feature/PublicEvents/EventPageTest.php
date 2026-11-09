<?php

use App\Enums\BibDetectionSource;
use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Páginas públicas del evento (1.12): la página con el buscador, los
 * resultados por dorsal y las fotos no identificadas. Se ven sin cuenta.
 */
beforeEach(function () {
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
    PhotographerProfile::query()->where('user_id', $this->enrollment->user_id)->update(['display_name' => 'Esteban Benítez']);
});

/**
 * Foto lista del evento, con estos dorsales: número => [estado, origen].
 *
 * @param  array<string, array{0: string, 1?: BibDetectionSource}>  $bibs
 * @param  array<string, mixed>  $attributes
 */
function publicPhoto(EventPhotographer $enrollment, array $bibs = [], array $attributes = []): Photo
{
    $photo = Photo::factory()->ready()->uploadedBy($enrollment)->create($attributes);

    foreach ($bibs as $number => $bib) {
        [$status, $source] = $bib + [1 => BibDetectionSource::Ocr];

        BibDetection::factory()->for($photo)->state([
            'bib_number' => (string) $number,
            'status' => $status,
            'source' => $source,
        ])->create();
    }

    return $photo;
}

function colombiaTime(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Bogota');
}

test('a draft event has no public pages', function (string $route, array $query) {
    $draft = Event::factory()->withRules()->create();

    $this->get(route($route, [$draft, ...$query]))->assertNotFound();
})->with([
    'event page' => ['events.show', []],
    'results' => ['events.results', ['dorsal' => '612']],
    'unidentified' => ['events.unidentified', []],
]);

test('anyone sees the event page with its search, prices and sample photos', function () {
    publicPhoto($this->enrollment, ['612' => ['confirmed']]);
    publicPhoto($this->enrollment);
    Photo::factory()->processed()->uploadedBy($this->enrollment)->create();
    Photo::factory()->ready()->uploadedBy($this->enrollment)->create(['status' => PhotoStatus::Hidden]);
    $this->event->rules->update(['bib_min' => 1, 'bib_max' => 3000]);

    $this->get(route('events.show', $this->event))
        ->assertOk()
        ->assertSee('rel="preload" as="image"', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/show')
            ->where('event.slug', $this->event->slug)
            ->where('event.name', $this->event->name)
            ->where('event.startTime', '06:00')
            ->where('event.bibRange', [1, 3000])
            ->where('event.photoPrice', 12000)
            ->where('event.packagePrice', 45000)
            ->where('event.presaleEndsAt', null)
            ->where('event.salesEnded', false)
            ->where('event.photoCount', 2)
            ->where('event.unidentifiedCount', 1)
            ->where('photographers', ['Esteban Benítez'])
            ->has('gallery', 2)
            ->where('gallery.0.image.credit.author', 'Esteban Benítez'));
});

test('the bib search shows the photos with that bib confirmed, from any source', function () {
    $ocr = publicPhoto($this->enrollment, ['612' => ['confirmed']], ['taken_at' => '2026-10-04 07:10:00']);
    $manual = publicPhoto($this->enrollment, ['612' => ['confirmed', BibDetectionSource::Manual]], ['taken_at' => '2026-10-04 07:20:00']);
    $face = publicPhoto($this->enrollment, ['612' => ['confirmed', BibDetectionSource::Face]], ['taken_at' => '2026-10-04 07:00:00']);
    publicPhoto($this->enrollment, ['612' => ['suggested']]);
    publicPhoto($this->enrollment, ['612' => ['rejected']]);
    publicPhoto($this->enrollment, ['1534' => ['confirmed']]);
    $hidden = publicPhoto($this->enrollment, ['612' => ['confirmed']]);
    $hidden->forceFill(['status' => PhotoStatus::Hidden])->save();

    $other = EventPhotographer::factory()->create();
    publicPhoto($other, ['612' => ['confirmed']]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/results')
            ->where('bib', '612')
            ->where('event.slug', $this->event->slug)
            ->where('photos', fn ($photos) => collect($photos)->pluck('id')->all() === [$face->id, $ocr->id, $manual->id]));
});

test('a photo with two runners shows up for each of their bibs', function () {
    $friends = publicPhoto($this->enrollment, ['612' => ['confirmed'], '1534' => ['confirmed']]);

    foreach (['612', '1534'] as $bib) {
        $this->get(route('events.results', [$this->event, 'dorsal' => $bib]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('photos', 1)
                ->where('photos.0.id', $friends->id));
    }
});

test('the bib is searched without leading zeros or punctuation', function () {
    $photo = publicPhoto($this->enrollment, ['612' => ['confirmed']]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '#0612']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bib', '612')
            ->where('photos.0.id', $photo->id));
});

test('a search that is not a bib goes back to the event page', function (string $bib) {
    $this->get(route('events.results', [$this->event, 'dorsal' => $bib]))
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHasErrors('dorsal');
})->with(['letters' => '61a2', 'empty' => '', 'too long' => '123456789012']);

test('the unidentified section has the ready photos without a confirmed bib', function () {
    $noBib = publicPhoto($this->enrollment, [], ['taken_at' => '2026-10-04 07:00:00']);
    $suggested = publicPhoto($this->enrollment, ['612' => ['suggested']], ['taken_at' => '2026-10-04 07:05:00']);
    $reviewed = publicPhoto($this->enrollment, ['21' => ['rejected']], [
        'taken_at' => '2026-10-04 07:10:00',
        'bibs_reviewed_at' => now(),
    ]);
    // Uno confirmado y otro sugerido: ya tiene dorsal, no es no identificada (§4.3).
    publicPhoto($this->enrollment, ['612' => ['confirmed'], '1534' => ['suggested']]);
    Photo::factory()->processed()->uploadedBy($this->enrollment)->create();

    $this->get(route('events.unidentified', $this->event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/unidentified')
            ->where('photos', fn ($photos) => collect($photos)->pluck('id')->all() === [$noBib->id, $suggested->id, $reviewed->id])
            ->where('pagination.total', 3)
            ->where('pagination.lastPage', 1));
});

test('the unidentified photos come 24 per page', function () {
    Photo::factory()->ready()->uploadedBy($this->enrollment)->count(25)->create();

    $this->get(route('events.unidentified', [$this->event, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 1)
            ->where('pagination.currentPage', 2)
            ->where('pagination.lastPage', 2)
            ->where('pagination.total', 25));
});

test('during the presale the package shows its presale price until the upload closes', function () {
    $this->event->update(['event_date' => '2026-11-15', 'start_time' => '06:00']);
    $this->event->rules->update([
        'presale_package_price' => 35000,
        'upload_deadline' => colombiaTime('2026-11-16 23:59:59'),
    ]);
    $this->travelTo(colombiaTime('2026-11-15 08:00'));

    // Sin fotos todavía no abre.
    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.packagePrice', 45000)
            ->where('event.presaleEndsAt', null));

    publicPhoto($this->enrollment, ['612' => ['confirmed']]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 1)
            ->where('event.photoPrice', 12000)
            ->where('event.packagePrice', 35000)
            ->where('event.regularPackagePrice', 45000)
            ->where('event.presaleEndsAt', '2026-11-16T23:59:59-05:00'));

    $this->travelTo(colombiaTime('2026-11-17 00:00'));

    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.packagePrice', 45000)
            ->where('event.presaleEndsAt', null));
});

test('with a presale end time the package goes back to its price at that time', function () {
    $this->event->update(['event_date' => '2026-11-15', 'start_time' => '06:00']);
    $this->event->rules->update([
        'presale_package_price' => 35000,
        'presale_ends_at' => colombiaTime('2026-11-15 20:00'),
        'upload_deadline' => colombiaTime('2026-11-16 23:59:59'),
    ]);
    publicPhoto($this->enrollment, ['612' => ['confirmed']]);
    $this->travelTo(colombiaTime('2026-11-15 19:59'));

    $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.packagePrice', 35000)
            ->where('event.presaleEndsAt', '2026-11-15T20:00:00-05:00'));

    // Los fotógrafos siguen subiendo, pero el paquete ya va a su precio normal.
    $this->travelTo(colombiaTime('2026-11-15 20:00'));

    $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.packagePrice', 45000)
            ->where('event.presaleEndsAt', null));
});

test('after the end of sales the photos are still shown but marked as no longer for sale', function () {
    $photo = publicPhoto($this->enrollment, ['612' => ['confirmed']]);
    $this->event->rules->update(['sales_end_at' => colombiaTime('2026-10-20')->endOfDay()]);

    $this->travelTo(colombiaTime('2026-10-20 23:59'));
    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.salesEnded', false));

    $this->travelTo(colombiaTime('2026-10-21 00:00'));
    $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.salesEnded', true)
            ->where('event.salesEndAt', '2026-10-20T23:59:59-05:00')
            ->where('photos.0.id', $photo->id));
});

test('the public pages only carry the watermarked previews', function () {
    $photo = publicPhoto($this->enrollment, ['612' => ['confirmed']], ['width' => 4000, 'height' => 6000]);

    $response = $this->get(route('events.results', [$this->event, 'dorsal' => '612']));

    $response->assertDontSee($photo->original_path, escape: false)
        ->assertDontSee((string) $photo->ocr_path, escape: false)
        ->assertDontSee((string) $photo->thumb_path, escape: false)
        ->assertInertia(fn (Assert $page) => $page
            // Vistas previas de 480, 800 y 1200 px de lado largo: en una foto vertical, su ancho.
            ->where('photos.0.image.srcSet', fn (string $srcSet) => str_contains($srcSet, $photo->preview_path.'-480.webp 320w')
                && str_contains($srcSet, $photo->preview_path.'-800.webp 533w')
                && str_contains($srcSet, $photo->preview_path.'-1200.webp 800w'))
            ->where('photos.0.image.maxWidth', 800)
            ->where('photos.0.image.width', 4000)
            ->where('photos.0.image.height', 6000));
});

test('a closed event keeps its public pages', function () {
    $this->event->forceFill(['status' => EventStatus::Closed])->save();

    $this->get(route('events.show', $this->event))->assertOk();
    $this->get(route('events.unidentified', $this->event))->assertOk();
});
