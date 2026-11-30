<?php

use App\Enums\BibDetectionStatus;
use App\Enums\EventStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Support\CartLine;
use App\Support\Media;
use App\Support\OrderLine;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Con cifras fijas (1.34) el dorsal se guarda y se busca sin ceros, pero se
 * muestra como se imprime: el 5 es «005».
 */
beforeEach(function () {
    Storage::fake(Media::diskName());
    $this->event = Event::factory()->published(['bib_min' => 1, 'bib_max' => 999, 'bib_digits' => 3])->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
    $this->photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
});

test('the public pages get the digits of the bibs and the bib without zeros', function () {
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '5', 'status' => BibDetectionStatus::Confirmed]);

    $this->get(route('events.results', [$this->event, 'dorsal' => '005']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bib', '5')
            ->where('event.bibDigits', 3)
            ->where('event.bibRange', [1, 999]));
});

test('without zero padded bibs the public pages get no digits', function () {
    $this->event->rules->update(['bib_digits' => null]);

    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('event.bibDigits', null));
});

test('the lines of the order show the bib with its zeros', function () {
    $line = OrderLine::fromCart(CartLine::bibPackage('package-5', '5', 30000), $this->event->fresh());

    expect($line['bib'])->toBe('005');

    $this->event->rules->update(['bib_digits' => null]);

    expect(OrderLine::fromCart(CartLine::bibPackage('package-5', '5', 30000), $this->event->fresh())['bib'])->toBe('5');
});

test('the bib review gets the digits and what the OCR read', function () {
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '6', 'detected_text' => '6', 'status' => BibDetectionStatus::Rejected]);

    $this->actingAs($this->event->organizer)
        ->get(route('organizer.events.bibs.index', [$this->event, 'filter' => 'all']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.bibDigits', 3)
            ->where('photos.0.bibs.0.number', '6')
            ->where('photos.0.bibs.0.detectedText', '6'));
});

test('the messages of the bib review show the bib with its zeros', function () {
    $detection = BibDetection::factory()->for($this->photo)->suggested()->create(['bib_number' => '5']);

    $this->actingAs($this->event->organizer)
        ->from(route('organizer.events.bibs.index', $this->event))
        ->post(route('organizer.events.bibs.confirm', [$this->event, $this->photo, $detection]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Dorsal 005 confirmado.']);
});

test('the photographer sees the bibs of their photos with their zeros', function () {
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '5', 'status' => BibDetectionStatus::Confirmed]);

    $this->actingAs($this->enrollment->photographer)
        ->get(route('photographer.photos.index', ['event' => $this->event->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('photos.0.bibs.0.number', '005'));
});
