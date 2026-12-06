<?php

use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Paneles de ventas del fotógrafo y del organizador (tarea 1.17). Una foto
 * cuenta como vendida por cada foto suelta pagada y por cada paquete en
 * cuyo reparto entra; un paquete sin repartir no cuenta todavía. Nadie más
 * que el admin ve quién compró (§12, decisión 22).
 */

// El correo de la compra no hace falta aquí.
beforeEach(fn () => Notification::fake());

function panelEvent(): Event
{
    return Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create();
}

function panelPhotographer(Event $event, string $name): EventPhotographer
{
    $enrollment = EventPhotographer::factory()->for($event)->create();
    $enrollment->photographer->photographerProfile->forceFill(['display_name' => $name])->save();

    return $enrollment;
}

/**
 * Fotos listas del fotógrafo con el dorsal confirmado. Suma su cupo, como
 * ConfirmPhotoUpload.
 *
 * @return Collection<int, Photo>
 */
function panelPhotos(EventPhotographer $enrollment, int $count, ?string $bib = null): Collection
{
    $enrollment->increment('photos_count', $count);

    return collect(range(1, $count))->map(function () use ($enrollment, $bib): Photo {
        $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);

        if ($bib !== null) {
            BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
        }

        return $photo;
    });
}

/**
 * Una orden pagada y registrada: fotos sueltas y paquetes por dorsal.
 *
 * @param  list<Photo|string>  $items
 */
function panelSale(Event $event, array $items, ?User $buyer = null): Order
{
    $lines = array_map(fn (Photo|string $item): array => $item instanceof Photo
        ? ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => $event->rules->photo_price]
        : ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => $event->rules->package_price], $items);

    $order = Order::factory()->for($event)->paid()
        ->when($buyer !== null, fn ($factory) => $factory->for($buyer, 'buyer')->state(['buyer_email' => $buyer->email]))
        ->create(['subtotal' => array_sum(array_column($lines, 'price'))]);
    $order->items()->createMany($lines);
    app(RecordSale::class)->handle($order);

    return $order;
}

function panelSettle(Order $order): void
{
    $order->items()->where('type', OrderItemType::Package)->get()
        ->each(fn (OrderItem $item) => app(SettlePackage::class)->handle($item));
}

/**
 * Lo que recibió el fotógrafo en el libro.
 */
function panelEarned(User $photographer): int
{
    return (int) LedgerEntry::query()
        ->where('beneficiary_type', BeneficiaryType::Photographer)
        ->where('beneficiary_id', $photographer->id)
        ->sum('amount');
}

test('the photographer dashboard counts every photo of a package and the money of the ledger', function () {
    $this->travelTo(now()->setDate(2026, 10, 14)->setTime(10, 0));

    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $beto = panelPhotographer($event, 'Beto');
    $single = panelPhotos($ana, 1)->first();
    panelPhotos($ana, 3, '612');
    panelPhotos($beto, 2, '612');

    $order = panelSale($event, [$single, '612']);
    panelSettle($order);
    $package = $order->items()->where('type', OrderItemType::Package)->sole();
    $photo = $order->items()->where('type', OrderItemType::Photo)->sole();
    $earned = panelEarned($ana->photographer);

    expect($earned)->toBeGreaterThan(0);

    $this->actingAs($ana->photographer)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/dashboard')
            ->where('period', '2026-10')
            ->where('event', ['slug' => $event->slug, 'name' => $event->name, 'date' => $event->event_date->toDateString()])
            // Todo sigue pendiente: la subida no ha cerrado.
            ->where('balances', ['pending' => $earned, 'available' => 0, 'settling' => 0, 'paid' => 0])
            // La foto suelta y las 3 fotos suyas del paquete.
            ->where('month', ['sales' => 2, 'net' => $earned, 'photos' => 4])
            ->has('sales', 2)
            ->where('sales.0.id', $package->id)
            ->where('sales.0.type', 'package')
            // El dorsal del paquete identificaría a quien compró (§12, decisión 22).
            ->missing('sales.0.bib')
            ->where('sales.0.photos', 3)
            ->where('sales.0.net', (int) $package->ledgerEntries()->where('beneficiary_id', $ana->user_id)->sum('amount'))
            ->where('sales.1.id', $photo->id)
            ->where('sales.1.type', 'photo')
            ->where('sales.1.photos', 1)
            ->where('rankingUrl', route('photographer.events.ranking', $event)));
});

test('the balance becomes available when the upload closes and paid when it is paid out', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-14 10:00', 'America/Bogota'));

    $event = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500, 'upload_deadline' => now()->addDays(2)])->create();
    $ana = panelPhotographer($event, 'Ana');
    panelSale($event, panelPhotos($ana, 1)->all());
    // Otro evento suyo, con la subida abierta unos días más.
    $later = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500, 'upload_deadline' => now()->addDays(6)])->create();
    $enrollment = EventPhotographer::factory()->for($later)->for($ana->photographer, 'photographer')->create();
    panelSale($later, panelPhotos($enrollment, 1)->all());

    [$older, $newer] = LedgerEntry::query()->where('beneficiary_id', $ana->user_id)->orderBy('id')->get()->all();
    $balances = fn () => $this->actingAs($ana->photographer)->get(route('dashboard'))->inertiaProps('balances');

    expect($balances())->toBe(['pending' => $older->amount + $newer->amount, 'available' => 0, 'settling' => 0, 'paid' => 0]);

    $this->travelTo($event->rules->upload_deadline->addMinute());

    // La primera ya entra al próximo corte aunque el libro siga en «pending» (1.42).
    expect($older->fresh()->status)->toBe(LedgerEntryStatus::Pending)
        ->and($balances())->toBe(['pending' => $newer->amount, 'available' => $older->amount, 'settling' => 0, 'paid' => 0]);

    $older->forceFill(['status' => LedgerEntryStatus::Paid])->save();

    expect($balances())->toBe(['pending' => $newer->amount, 'available' => 0, 'settling' => 0, 'paid' => $older->amount]);
});

test('the month counts only the sales of this month in Colombia', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    [$old, $new] = panelPhotos($ana, 2)->all();

    $this->travelTo(CarbonImmutable::parse('2026-09-30 23:30', 'America/Bogota'));
    panelSale($event, [$old]);

    $this->travelTo(CarbonImmutable::parse('2026-10-01 00:30', 'America/Bogota'));
    panelSale($event, [$new]);
    $newEarned = (int) LedgerEntry::query()->where('beneficiary_id', $ana->user_id)->latest('id')->value('amount');

    $this->actingAs($ana->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('period', '2026-10')
            ->where('month', ['sales' => 1, 'net' => $newEarned, 'photos' => 1])
            ->has('sales', 2));
});

test('a package that is not split yet does not count for its photographers', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    panelPhotos($ana, 3, '612');
    panelSale($event, ['612']);

    $this->actingAs($ana->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('balances', ['pending' => 0, 'available' => 0, 'settling' => 0, 'paid' => 0])
            ->where('month', ['sales' => 0, 'net' => 0, 'photos' => 0])
            ->where('sales', [])
            // Sin ventas, el panel muestra el evento donde está aprobado.
            ->where('event.slug', $event->slug));

    $this->actingAs($ana->photographer)
        ->get(route('photographer.events.ranking', $event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ranking.0.sold', 0)
            ->where('ranking.0.earned', 0));
});

test('the dashboard links the uploader only while the upload is open', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');

    $this->travelTo($event->uploadOpensAt()->addHour());

    $this->actingAs($ana->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('uploadUrl', route('photographer.events.photos.create', $event)));

    $this->travelTo($event->uploadClosesAt()->addMinute());

    $this->actingAs($ana->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('uploadUrl', null));
});

test('a photographer without events sees the empty dashboard', function () {
    $photographer = User::factory()->create()->assignRole([Role::Athlete, Role::Photographer]);

    $this->actingAs($photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event', null)
            ->where('sales', [])
            ->where('uploadUrl', null)
            ->where('rankingUrl', null));
});

test('the sold photos gallery shows each photo once with how many times it sold', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $beto = panelPhotographer($event, 'Beto');
    [$photo, $inPackage] = panelPhotos($ana, 2, '612')->all();
    panelPhotos($beto, 1, '612');
    panelPhotos($ana, 1);

    // Suelta y en el paquete del 612: la primera se vendió dos veces.
    panelSale($event, [$photo]);
    panelSettle(panelSale($event, ['612']));

    $this->actingAs($ana->photographer)
        ->get(route('photographer.sales.photos'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/sales/photos')
            ->where('totals', ['photos' => 2, 'sales' => 3])
            ->has('photos', 2)
            ->where('photos', fn (Collection $photos) => $photos->pluck('times', 'id')->sortKeys()->all() === [$photo->id => 2, $inPackage->id => 1])
            ->where('events', [['id' => $event->id, 'name' => $event->name, 'date' => $event->event_date->toDateString()]]));
});

test('the sold photos gallery filters by event and ignores events without sales', function () {
    $first = panelEvent();
    $second = panelEvent();
    $photographer = User::factory()->create()->assignRole([Role::Athlete, Role::Photographer]);
    $inFirst = EventPhotographer::factory()->for($first)->by($photographer)->create();
    $inSecond = EventPhotographer::factory()->for($second)->by($photographer)->create();
    panelSale($first, [panelPhotos($inFirst, 1)->first()]);
    panelSale($second, [panelPhotos($inSecond, 1)->first()]);
    $foreign = panelEvent();

    $this->actingAs($photographer)
        ->get(route('photographer.sales.photos', ['event' => $first->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventId', $first->id)
            ->has('photos', 1)
            ->where('photos.0.event', $first->name)
            ->has('events', 2));

    $this->actingAs($photographer)
        ->get(route('photographer.sales.photos', ['event' => $foreign->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('eventId', null)
            ->has('photos', 2));
});

test('the ranking orders by photos sold and only names the photographer looking at it', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $beto = panelPhotographer($event, 'Beto');
    $caro = panelPhotographer($event, 'Caro');
    EventPhotographer::factory()->for($event)->pending()->create();
    EventPhotographer::factory()->for($event)->rejected()->create();

    $anaPhotos = panelPhotos($ana, 2);
    panelPhotos($beto, 4, '612');
    panelSale($event, [$anaPhotos->first()]);
    panelSettle(panelSale($event, ['612']));

    $this->actingAs($ana->photographer)
        ->get(route('photographer.events.ranking', $event))
        ->assertOk()
        ->assertDontSee('Beto')
        ->assertDontSee('Caro')
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/events/ranking')
            ->has('ranking', 3)
            ->where('ranking.0', [
                'position' => 1,
                'name' => null,
                'isViewer' => false,
                'uploaded' => 4,
                'sold' => 4,
                'earned' => panelEarned($beto->photographer),
            ])
            ->where('ranking.1', [
                'position' => 2,
                'name' => 'Ana',
                'isViewer' => true,
                'uploaded' => 2,
                'sold' => 1,
                'earned' => panelEarned($ana->photographer),
            ])
            // Aprobada sin fotos: también sale.
            ->where('ranking.2', [
                'position' => 3,
                'name' => null,
                'isViewer' => false,
                'uploaded' => 0,
                'sold' => 0,
                'earned' => 0,
            ]));
});

test('only the photographers of the event see its ranking', function (Closure $viewer, int $status) {
    $event = panelEvent();
    panelPhotographer($event, 'Ana');

    $this->actingAs($viewer($event))
        ->get(route('photographer.events.ranking', $event))
        ->assertStatus($status);
})->with([
    'not enrolled' => [fn (Event $event) => EventPhotographer::factory()->create()->photographer, 403],
    'pending' => [fn (Event $event) => EventPhotographer::factory()->for($event)->pending()->create()->photographer, 403],
    'rejected' => [fn (Event $event) => EventPhotographer::factory()->for($event)->rejected()->create()->photographer, 403],
    'rejected with photos' => [fn (Event $event) => EventPhotographer::factory()->for($event)->rejected()->create(['photos_count' => 3])->photographer, 403],
    'organizer' => [fn (Event $event) => $event->organizer, 403],
]);

test('a draft has no ranking', function () {
    $enrollment = EventPhotographer::factory()->create();
    $enrollment->event->forceFill(['status' => 'draft'])->save();

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.ranking', $enrollment->event))
        ->assertNotFound();
});

test('the organizer sees uploads and sales of each photographer and their own commission, not what each earns', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $beto = panelPhotographer($event, 'Beto');
    panelPhotographer($event, 'Caro');
    $anaPhotos = panelPhotos($ana, 2);
    panelPhotos($beto, 3, '612');
    $buyer = User::factory()->create(['email' => 'comprador@example.com']);
    panelSale($event, [$anaPhotos->first()], $buyer);
    $package = panelSale($event, ['612'], $buyer);
    $event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();
    panelSettle($package);
    $commission = (int) LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Organizer)->sum('amount');

    $response = $this->actingAs($event->organizer)
        ->get(route('organizer.events.sales.index', $event))
        ->assertOk()
        ->assertDontSee('comprador@example.com')
        ->assertDontSee($buyer->name)
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/sales')
            ->where('photographers', [
                ['name' => 'Beto', 'uploaded' => 3, 'sold' => 3],
                ['name' => 'Ana', 'uploaded' => 2, 'sold' => 1],
                ['name' => 'Caro', 'uploaded' => 0, 'sold' => 0],
            ])
            ->where('totals', ['uploaded' => 5, 'sold' => 4])
            ->where('packagesPending', false)
            ->where('commission', [
                'pending' => $commission,
                'available' => 0,
                'settling' => 0,
                'paid' => 0,
                'total' => $commission,
            ]));

    expect(json_encode($response->inertiaProps()))->not->toContain('earned');
});

test('only the organizer of the event sees its sales', function () {
    $event = panelEvent();
    $other = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);

    $this->actingAs($other)
        ->get(route('organizer.events.sales.index', $event))
        ->assertForbidden();

    $this->actingAs(panelPhotographer($event, 'Ana')->photographer)
        ->get(route('organizer.events.sales.index', $event))
        ->assertForbidden();
});

test('a draft has no sales page', function () {
    $event = Event::factory()->withRules()->create();

    $this->actingAs($event->organizer)
        ->get(route('organizer.events.sales.index', $event))
        ->assertNotFound();
});

test('the photographer pages never show who bought', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $buyer = User::factory()->create(['name' => 'Compradora Privada', 'email' => 'compradora@example.com']);
    panelPhotos($ana, 1, '612');
    panelSettle(panelSale($event, [panelPhotos($ana, 1)->first(), '612'], $buyer));

    foreach ([route('dashboard'), route('photographer.sales.photos'), route('photographer.events.ranking', $event)] as $url) {
        $this->actingAs($ana->photographer)
            ->get($url)
            ->assertOk()
            ->assertDontSee('compradora@example.com')
            ->assertDontSee('Compradora Privada');
    }
});

test('an organizer who photographs their own event does not see what the others earn in its ranking', function () {
    $event = panelEvent();
    $event->organizer->assignRole(Role::Photographer);
    $own = EventPhotographer::factory()->for($event)->by($event->organizer)->create();
    $beto = panelPhotographer($event, 'Beto');
    $caro = panelPhotographer($event, 'Caro');
    panelSale($event, [panelPhotos($own, 1)->first()]);
    // Beto y Caro venden lo mismo: lo ganado no puede decidir su orden.
    panelSale($event, [panelPhotos($caro, 1)->first()]);
    panelSale($event, [panelPhotos($beto, 1)->first()]);

    $this->actingAs($event->organizer)
        ->get(route('photographer.events.ranking', $event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ranking', fn (Collection $rows) => $rows->every(fn (array $row): bool => $row['isViewer'] ? $row['earned'] === panelEarned($event->organizer) : $row['earned'] === null)));
});

test('a photo in two packages counts twice in the ranking and for the organizer', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $photo = panelPhotos($ana, 1, '612')->first();
    BibDetection::factory()->for($photo)->create(['bib_number' => '700']);
    panelSettle(panelSale($event, ['612', '700']));

    $this->actingAs($ana->photographer)
        ->get(route('photographer.events.ranking', $event))
        ->assertInertia(fn (Assert $page) => $page->where('ranking.0.sold', 2));

    $this->actingAs($event->organizer)
        ->get(route('organizer.events.sales.index', $event))
        ->assertInertia(fn (Assert $page) => $page->where('photographers.0.sold', 2));
});

test('the pages warn while there are packages not split yet', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    panelPhotos($ana, 1, '612');
    $order = panelSale($event, ['612']);

    $pending = fn (string $url, User $user): bool => $this->actingAs($user)->get($url)->inertiaProps('packagesPending');

    expect($pending(route('photographer.events.ranking', $event), $ana->photographer))->toBeTrue()
        ->and($pending(route('organizer.events.sales.index', $event), $event->organizer))->toBeTrue();

    panelSettle($order);

    expect($pending(route('photographer.events.ranking', $event), $ana->photographer))->toBeFalse()
        ->and($pending(route('organizer.events.sales.index', $event), $event->organizer))->toBeFalse();
});

test('an order that is no longer paid does not count', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    $order = panelSale($event, [panelPhotos($ana, 1)->first()]);
    $order->forceFill(['status' => OrderStatus::Refunded])->save();

    $this->actingAs($ana->photographer)
        ->get(route('photographer.sales.photos'))
        ->assertInertia(fn (Assert $page) => $page->where('photos', [])->where('totals.sales', 0));
});

test('the dashboard links the uploader of another event whose upload is open', function () {
    $past = panelEvent();
    $current = panelEvent();
    $photographer = User::factory()->create()->assignRole([Role::Athlete, Role::Photographer]);
    $inPast = EventPhotographer::factory()->for($past)->by($photographer)->create();
    EventPhotographer::factory()->for($current)->by($photographer)->create();
    panelSale($past, [panelPhotos($inPast, 1)->first()]);
    $this->travelTo($current->uploadOpensAt()->addHour());
    $past->rules->forceFill(['upload_deadline' => now()->subDay()])->save();

    $this->actingAs($photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('event.slug', $past->slug)
            ->where('uploadUrl', route('photographer.events.photos.create', $current)));
});

test('the sold photos gallery pages through every sold photo', function () {
    $event = panelEvent();
    $ana = panelPhotographer($event, 'Ana');
    panelPhotos($ana, 25, '612');
    panelSettle(panelSale($event, ['612']));

    $this->actingAs($ana->photographer)
        ->get(route('photographer.sales.photos'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 24)
            ->where('pagination.total', 25)
            ->where('pagination.lastPage', 2));

    $this->actingAs($ana->photographer)
        ->get(route('photographer.sales.photos', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('photos', 1));
});
