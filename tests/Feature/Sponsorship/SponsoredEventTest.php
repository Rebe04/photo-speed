<?php

use App\Actions\Payouts\GetFinances;
use App\Actions\Photos\ConfirmPhotoUpload;
use App\Actions\Sales\SettlePackage;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Notifications\SponsoredModeChanged;
use App\Support\Media;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El evento patrocinado (§3.6, tarea 1.28): el organizador paga por
 * adelantado un paquete de fotos, el cupo del evento, y los competidores
 * descargan gratis el paquete de su dorsal. Nada entra al libro. El modo se
 * decide en borrador; ya publicado, solo el superadmin lo cambia, antes de
 * que haya fotos y de que empiece el evento, y los inscritos aceptan otra vez.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 10:00'));
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->published()
        ->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00', 'sponsored' => true]);
});

function sponsoredPhotographer(): User
{
    return PhotographerProfile::factory()->verified()->create()->user->assignRole([Role::Athlete, Role::Photographer]);
}

/**
 * Inscrito con el modo actual del evento ya aceptado.
 *
 * @param  array<string, mixed>  $attributes
 */
function sponsoredEnrollment(Event $event, array $attributes = []): EventPhotographer
{
    return EventPhotographer::factory()->for($event)->create(['accepted_sponsored' => $event->sponsored, ...$attributes]);
}

/**
 * @return array{files: list<array{name: string, content_type: string, size: int}>}
 */
function sponsoredFiles(int $count): array
{
    return ['files' => array_map(fn (int $i): array => ['name' => "IMG_{$i}.jpg", 'content_type' => 'image/jpeg', 'size' => 1_000_000], range(1, $count))];
}

function sponsoredReadyPhoto(EventPhotographer $enrollment, string $bib = '612'): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

    return $photo;
}

test('only the super admin sets an event as sponsored', function () {
    $draft = Event::factory()->for($this->organizer, 'organizer')->withRules()->create();
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)->put(route('admin.sponsored.events.update', $draft), ['sponsored' => true])->assertForbidden();
    $this->actingAs($this->organizer)->put(route('admin.sponsored.events.update', $draft), ['sponsored' => true])->assertForbidden();
    $this->actingAs($admin)->get(route('admin.sponsored.index'))->assertForbidden();

    $this->actingAs($this->super)
        ->put(route('admin.sponsored.events.update', $draft), ['sponsored' => true])
        ->assertRedirect(route('admin.sponsored.index'));

    expect($draft->refresh()->sponsored)->toBeTrue();

    // En borrador nadie estaba inscrito: no hay a quién avisar.
    Notification::assertNothingSent();
});

test('once published only the super admin changes it, before photos and before the event, and the enrolled accept again', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->published()
        ->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00']);
    $approved = sponsoredEnrollment($event);
    $pending = EventPhotographer::factory()->pending()->for($event)->create(['accepted_sponsored' => false]);
    $rejected = EventPhotographer::factory()->rejected()->for($event)->create();
    $own = EventPhotographer::factory()->for($event)->by($this->organizer)->create();

    $this->actingAs($this->super)
        ->put(route('admin.sponsored.events.update', $event), ['sponsored' => true])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo([$approved->photographer, $pending->photographer], SponsoredModeChanged::class);
    Notification::assertNotSentTo([$rejected->photographer, $this->organizer], SponsoredModeChanged::class);

    $event->refresh();

    expect($approved->refresh()->setRelation('event', $event)->needsSponsoredAcceptance())->toBeTrue()
        // El organizador lo pactó: no acepta nada.
        ->and($own->refresh()->setRelation('event', $event)->needsSponsoredAcceptance())->toBeFalse();

    // Con fotos subidas ya no cambia.
    Photo::factory()->uploadedBy($approved)->create();

    $this->actingAs($this->super)
        ->put(route('admin.sponsored.events.update', $event), ['sponsored' => false])
        ->assertSessionHasErrors(['sponsored' => 'El evento ya tiene fotos: su modo ya no puede cambiar.']);

    expect($event->refresh()->sponsored)->toBeTrue();
});

test('a published event cannot change its mode once it started', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-15 06:00'));

    $this->actingAs($this->super)
        ->put(route('admin.sponsored.events.update', $this->event), ['sponsored' => false])
        ->assertSessionHasErrors(['sponsored' => 'El evento ya empezó: su modo ya no puede cambiar.']);
});

test('the super admin registers the packages the organizer paid, only in a sponsored event', function () {
    $this->actingAs($this->super)
        ->post(route('admin.sponsored.packages.store', $this->event), ['photos' => 500, 'amount' => 600000, 'method' => 'transfer', 'reference' => ' TX-1 '])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->super)
        ->post(route('admin.sponsored.packages.store', $this->event), ['photos' => 200, 'amount' => 240000, 'method' => 'nequi']);

    expect($this->event->sponsoredPhotosQuota())->toBe(700)
        ->and(SponsorPackage::query()->oldest('id')->first()->only(['reference', 'created_by']))->toBe(['reference' => 'TX-1', 'created_by' => $this->super->id]);

    $normal = Event::factory()->published()->create();

    $this->actingAs($this->super)
        ->post(route('admin.sponsored.packages.store', $normal), ['photos' => 10, 'amount' => 1, 'method' => 'cash'])
        ->assertSessionHasErrors(['photos' => 'Solo un evento patrocinado tiene paquetes de fotos.']);

    $this->actingAs(User::factory()->create()->assignRole(Role::Admin))
        ->post(route('admin.sponsored.packages.store', $this->event), ['photos' => 10, 'amount' => 1, 'method' => 'cash'])
        ->assertForbidden();

    $this->actingAs($this->super)
        ->get(route('admin.sponsored.index', ['q' => $normal->name]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sponsored')
            ->has('events', 1)
            ->where('events.0.quota', 700)
            ->where('events.0.used', 0)
            ->has('events.0.packages', 2)
            ->where('results.0.id', $normal->id)
            ->where('results.0.lockedReason', null));
});

test('the search ignores accents and case, and shows the events that can no longer change with the reason', function () {
    $draft = Event::factory()->for($this->organizer, 'organizer')->create(['name' => 'CUADRILLAS DE SAN MARTÍN']);
    $selling = Event::factory()->for($this->organizer, 'organizer')->published()
        ->create(['name' => 'Cuadrillas de San Martín 2025', 'status' => EventStatus::Selling, 'event_date' => '2026-11-15']);
    Photo::factory()->uploadedBy(sponsoredEnrollment($selling))->create();
    $closed = Event::factory()->for($this->organizer, 'organizer')->published()
        ->create(['name' => 'Cuadrillas de San Martin 2024', 'status' => EventStatus::Closed, 'event_date' => '2026-11-15']);

    $expected = collect([
        $draft->id => null,
        $selling->id => 'El evento ya tiene fotos: su modo ya no puede cambiar.',
        $closed->id => 'Este evento ya cerró.',
    ])->sortKeys()->all();

    foreach (['cuadrillas de san martin', 'San Martín', 'CUADRILLAS'] as $search) {
        $this->actingAs($this->super)
            ->get(route('admin.sponsored.index', ['q' => $search]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('results', fn ($results) => collect($results)->pluck('lockedReason', 'id')->sortKeys()->all() === $expected));
    }
});

test('the photographer accepts the conditions of the sponsored event to enroll', function () {
    $photographer = sponsoredPhotographer();

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $this->event))
        ->assertSessionHasErrors(['accept_sponsored' => 'Acepta las condiciones del evento patrocinado para inscribirte.']);

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $this->event), ['accept_sponsored' => true])
        ->assertSessionHasNoErrors();

    $enrollment = $this->event->enrollments()->sole();

    expect($enrollment->accepted_sponsored)->toBeTrue()
        ->and($enrollment->sponsored_accepted_at)->not->toBeNull();

    $this->actingAs($photographer)
        ->get(route('photographer.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.sponsored', true)
            ->where('enrollment.needsSponsored', false)
            ->where('enrollment.downloads', 0));
});

test('uploads stop at the photos the organizer paid, counting all the photographers', function () {
    Storage::fake(Media::diskName());
    Queue::fake();
    $first = sponsoredEnrollment($this->event, ['photos_count' => 3]);
    $second = sponsoredEnrollment($this->event);
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));

    // Sin paquete, la subida queda cerrada.
    $this->actingAs($second->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(1))
        ->assertJsonValidationErrors(['files' => 'El organizador todavía no ha pagado las fotos de este evento.']);

    SponsorPackage::factory()->for($this->event)->create(['photos' => 5]);

    $this->actingAs($second->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(3))
        ->assertJsonValidationErrors(['files' => 'Puedes subir 2 fotos más a este evento.']);

    $this->actingAs($second->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(2))
        ->assertOk()
        ->assertJsonPath('photosLeft', 2);

    $this->actingAs($second->photographer)
        ->get(route('photographer.events.photos.create', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('quota.eventLeft', 2)->where('quota.eventFull', null));

    $first->increment('photos_count', 2);

    $this->actingAs($second->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(1))
        ->assertJsonValidationErrors(['files' => 'El evento llegó al total de fotos que pagó el organizador.']);

    // Otro paquete agranda el cupo.
    SponsorPackage::factory()->for($this->event)->create(['photos' => 10]);

    $this->actingAs($second->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(10))
        ->assertOk();
});

test('the confirmation also stops at the quota of the event, and a discarded photo frees its place', function () {
    Storage::fake(Media::diskName());
    Queue::fake();
    SponsorPackage::factory()->for($this->event)->create(['photos' => 1]);
    $enrollment = sponsoredEnrollment($this->event);
    // La subida cuenta cuándo se escribió el archivo, con el reloj real.
    $this->event->rules->forceFill(['upload_deadline' => now()->addYears(5)])->save();
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));
    $disk = Storage::disk(Media::diskName());
    $disk->put("events/{$this->event->id}/a.jpg", 'a');
    $disk->put("events/{$this->event->id}/b.jpg", 'b');
    $confirm = app(ConfirmPhotoUpload::class);

    $confirm->handle($this->event, $enrollment->photographer, "events/{$this->event->id}/a.jpg", 'a.jpg');

    expect(fn () => $confirm->handle($this->event, $enrollment->photographer, "events/{$this->event->id}/b.jpg", 'b.jpg'))
        ->toThrow(ValidationException::class, 'El evento llegó al total de fotos que pagó el organizador.')
        ->and($disk->exists("events/{$this->event->id}/b.jpg"))->toBeFalse();

    // El pipeline descarta la duplicada: su lugar vuelve al cupo.
    $enrollment->refresh()->decrement('photos_count');

    expect($this->event->refresh()->sponsoredPhotosLeft())->toBe(1);
});

test('a photographer who has not accepted the new mode cannot upload until he accepts it', function () {
    Storage::fake(Media::diskName());
    Queue::fake();
    SponsorPackage::factory()->for($this->event)->create(['photos' => 50]);
    // Se inscribió cuando el evento era normal.
    $enrollment = EventPhotographer::factory()->for($this->event)->create(['accepted_sponsored' => false]);
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(1))
        ->assertJsonValidationErrors(['files' => 'Acepta las condiciones nuevas del evento para subir fotos.']);

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('window.needsSponsored', true)->where('window.isOpen', false));

    $this->actingAs($enrollment->photographer)
        ->post(route('photographer.events.sponsored-terms.store', $this->event))
        ->assertRedirect(route('photographer.events.show', $this->event));

    expect($enrollment->refresh()->accepted_sponsored)->toBeTrue();

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), sponsoredFiles(1))
        ->assertOk();
});

test('the competitor downloads the package of his bib for free, and nothing goes to the book', function () {
    $this->event->forceFill(['status' => EventStatus::Selling])->save();
    $enrollment = sponsoredEnrollment($this->event, ['photos_count' => 2]);
    $photo = sponsoredReadyPhoto($enrollment);
    sponsoredReadyPhoto($enrollment, '700');
    $buyer = User::factory()->create();

    $this->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.sponsored', true)
            ->where('event.packagePrice', 0)
            ->where('event.regularPackagePrice', 0));

    // Una foto suelta no se vende: sale del carrito.
    $this->actingAs($buyer)->post(route('events.cart.store', $this->event), ['items' => [
        ['id' => 'package-612', 'type' => 'package', 'bib' => '612'],
        ['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id],
    ]]);

    $summary = $this->get(route('events.checkout.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->has('lines', 1)->has('removed', 1)->where('total', 0));

    $this->post(route('events.checkout.confirm', $this->event), ['quote' => $summary->viewData('page')['props']['quote']])
        ->assertSessionHasNoErrors();

    $order = Order::query()->sole();

    expect($order->only(['status', 'subtotal', 'gateway', 'gateway_fee', 'coupon_id']))
        ->toBe(['status' => OrderStatus::Paid, 'subtotal' => 0, 'gateway' => 'sponsored', 'gateway_fee' => 0, 'coupon_id' => null])
        ->and($order->payments()->sole()->gateway)->toBe('sponsored')
        ->and($order->items()->sole()->entitlement)->not->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(0);

    // Nadie pagó: no hay nada que deshacer.
    $this->get(route('orders.show', $order))->assertInertia(fn (Assert $page) => $page->where('order.withdrawal', null));
    $this->post(route('orders.withdraw', $order))->assertSessionHasErrors(['withdrawal' => 'En este evento las fotos son gratis.']);

    // Al cerrar la subida, el paquete queda completo sin repartir nada.
    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()])->save();
    app(SettlePackage::class)->handle($order->items()->sole());

    expect($order->items()->sole()->settled_at)->not->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(0)
        ->and(app(GetFinances::class)->handle()['book']['difference'])->toBe(0);
});

test('a sponsored event has no coupons for the buyer nor for the organizer', function () {
    $enrollment = sponsoredEnrollment($this->event, ['photos_count' => 1]);
    sponsoredReadyPhoto($enrollment);
    Coupon::factory()->create(['code' => 'TODOS10']);

    $this->post(route('events.cart.store', $this->event), ['items' => [['id' => 'package-612', 'type' => 'package', 'bib' => '612']]]);
    $this->post(route('events.checkout.coupon.store', $this->event), ['coupon' => 'TODOS10'])
        ->assertSessionHasErrors(['coupon' => 'En este evento las fotos son gratis.']);

    $this->actingAs($this->organizer)->get(route('organizer.events.coupons.index', $this->event))->assertForbidden();
});

test('the organizer sees the photos paid and used, and finances show what he paid', function () {
    SponsorPackage::factory()->for($this->event)->create(['photos' => 300, 'amount' => 450000]);
    sponsoredEnrollment($this->event, ['photos_count' => 120]);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.sales.index', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.sponsored', true)
            ->where('sponsorship.quota', 300)
            ->where('sponsorship.used', 120)
            ->where('sponsorship.downloads', 0)
            ->has('sponsorship.packages', 1));

    expect(app(GetFinances::class)->handle()['sponsored'])->toMatchArray(['packages' => 1, 'photos' => 300, 'amount' => 450000, 'gatewayFees' => 0]);
});
