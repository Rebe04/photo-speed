<?php

use App\Actions\Orders\CreateOrder;
use App\Actions\Orders\PriceCart;
use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\EventRule;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\SelfieMatch;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Mínimo de fotos para el paquete (§3.3, tarea 1.40): con menos fotos que
 * las de las reglas no se ofrece ni se vende, porque sus sueltas salen más
 * baratas. En la preventa y en el evento patrocinado basta una.
 */
beforeEach(function () {
    $this->event = Event::factory()->published(['package_min_photos' => 4])->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
});

/**
 * Fotos listas del evento con ese dorsal confirmado.
 */
function minimumBibPhotos(EventPhotographer $enrollment, string $bib, int $count): void
{
    foreach (range(1, $count) as $ignored) {
        BibDetection::factory()->for(Photo::factory()->uploadedBy($enrollment)->ready()->create())->create(['bib_number' => $bib]);
    }
}

/**
 * Fotos listas del evento con una cara de esa persona.
 */
function minimumFacePhotos(EventPhotographer $enrollment, FacePerson $person, int $count): void
{
    foreach (range(1, $count) as $ignored) {
        FaceDetection::factory()->for(Photo::factory()->uploadedBy($enrollment)->ready()->create())->create(['face_person_id' => $person->id]);
    }
}

/**
 * Lleva el carrito al resumen y devuelve su respuesta.
 *
 * @param  list<array<string, mixed>>  $items
 */
function minimumCheckout(Event $event, array $items): TestResponse
{
    test()->post(route('events.cart.store', $event), ['items' => $items])
        ->assertRedirect(route('events.checkout.show', $event));

    return test()->get(route('events.checkout.show', $event));
}

test('the rules of an event ask for 4 photos unless the organizer chooses another number', function () {
    expect((new EventRule)->package_min_photos)->toBe(EventRule::DEFAULT_PACKAGE_MIN_PHOTOS)
        ->and(EventRule::DEFAULT_PACKAGE_MIN_PHOTOS)->toBe(4);

    $this->travelTo(CarbonImmutable::parse('2026-10-07 10:00', 'America/Bogota'));
    $organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $event = Event::factory()->for($organizer, 'organizer')->create(['event_date' => '2026-11-15', 'start_time' => '06:00']);
    $rules = fn (array $overrides = []): array => [
        'photo_price' => '12000',
        'package_price' => '45000',
        'organizer_fee_bps' => '500',
        'enrollment_mode' => 'open',
        'upload_deadline' => '2026-11-16',
        ...$overrides,
    ];

    $this->actingAs($organizer)->put(route('organizer.events.rules.update', $event), $rules())->assertSessionHasNoErrors();
    expect($event->rules()->value('package_min_photos'))->toBe(4);

    $this->put(route('organizer.events.rules.update', $event), $rules(['package_min_photos' => '6']))->assertSessionHasNoErrors();
    expect($event->rules()->value('package_min_photos'))->toBe(6);

    $this->put(route('organizer.events.rules.update', $event), $rules(['package_min_photos' => '0']))->assertSessionHasErrors('package_min_photos');
    $this->put(route('organizer.events.rules.update', $event), $rules(['package_min_photos' => '21']))->assertSessionHasErrors('package_min_photos');
    expect($event->rules()->value('package_min_photos'))->toBe(6);

    $this->get(route('organizer.events.rules.edit', $event))
        ->assertInertia(fn (Assert $page) => $page->where('rules.packageMinPhotos', 6));
});

test('the bib results offer the package only from the minimum', function () {
    minimumBibPhotos($this->enrollment, '7', 3);

    $this->get(route('events.results', [$this->event, 'dorsal' => '7']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/results')
            ->where('event.packageMinPhotos', 4)
            ->has('photos', 3)
            ->where('package', null));

    minimumBibPhotos($this->enrollment, '7', 1);

    $this->get(route('events.results', [$this->event, 'dorsal' => '7']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 4)
            ->where('package', ['bib' => '7', 'person' => null]));
});

test('the cart does not sell a bib package below the minimum, but its photos separately', function () {
    minimumBibPhotos($this->enrollment, '7', 3);
    $photo = Photo::query()->firstOrFail();

    minimumCheckout($this->event, [
        ['id' => 'package-7', 'type' => 'package', 'bib' => '7'],
        ['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id],
    ])->assertInertia(fn (Assert $page) => $page
        ->has('lines', 1)
        ->where('lines.0.id', "photo-{$photo->id}")
        ->where('removed.0.id', 'package-7')
        ->where('removed.0.reason', 'El paquete se ofrece desde 4 fotos. Compra tus fotos sueltas.'));

    minimumBibPhotos($this->enrollment, '7', 1);

    minimumCheckout($this->event, [['id' => 'package-7', 'type' => 'package', 'bib' => '7']])
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 1)
            ->where('lines.0.bib', '7')
            ->where('lines.0.price', 45000));
});

test('a package that fell below the minimum after it was priced is not ordered', function () {
    minimumBibPhotos($this->enrollment, '7', 4);
    $cart = app(PriceCart::class)->handle($this->event, [['id' => 'package-7', 'type' => 'package', 'bib' => '7']], null);
    Photo::query()->firstOrFail()->forceFill(['status' => PhotoStatus::Hidden])->save();

    expect(fn () => app(CreateOrder::class)->handle($this->event, $cart, null, 'ana@example.com'))
        ->toThrow(ValidationException::class, 'Tu carrito cambió. Revísalo antes de confirmar.');

    expect(Order::query()->exists())->toBeFalse();
});

test('the face package of a selfie search follows the same minimum', function () {
    $person = FacePerson::factory()->for($this->event)->create();
    minimumFacePhotos($this->enrollment, $person, 3);
    $this->withSession([SelfieMatch::sessionKey($this->event->id) => ['people' => [$person->id], 'faces' => []]]);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/events/selfie')
            ->has('photos', 3)
            ->where('package', null));

    minimumCheckout($this->event, [['id' => "package-person-{$person->id}", 'type' => 'package', 'person' => $person->id]])
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines', [])
            ->where('removed.0.reason', 'El paquete se ofrece desde 4 fotos. Compra tus fotos sueltas.'));

    minimumFacePhotos($this->enrollment, $person, 1);

    $this->get(route('events.selfie.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('package', ['bib' => null, 'person' => $person->id]));
});

test('in the presale one photo is enough, because the package is incomplete on purpose', function () {
    $event = Event::factory()->published([
        'presale_package_price' => 35000,
        'upload_deadline' => now()->addDay(),
        'package_min_photos' => 4,
    ])->create(['status' => EventStatus::Selling]);
    minimumBibPhotos(EventPhotographer::factory()->create(['event_id' => $event->id]), '7', 1);

    expect($event->isPresaleOpen())->toBeTrue()
        ->and($event->packageMinPhotosAt())->toBe(1);

    $this->get(route('events.results', [$event, 'dorsal' => '7']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.packageMinPhotos', 1)
            ->where('package', ['bib' => '7', 'person' => null]));

    minimumCheckout($event, [['id' => 'package-7', 'type' => 'package', 'bib' => '7']])
        ->assertInertia(fn (Assert $page) => $page
            ->has('lines', 1)
            ->where('lines.0.price', 35000));

    // Al cerrar la preventa rige el mínimo de las reglas.
    $this->travel(2)->days();

    expect($event->fresh()->packageMinPhotosAt())->toBe(4);
});

test('the free package of a sponsored event has no minimum, because there are no single photos', function () {
    $this->event->forceFill(['sponsored' => true])->save();
    minimumBibPhotos($this->enrollment, '7', 1);

    expect($this->event->fresh()->packageMinPhotosAt())->toBe(1);

    $this->get(route('events.results', [$this->event, 'dorsal' => '7']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.packageMinPhotos', 1)
            ->where('package', ['bib' => '7', 'person' => null]));
});
