<?php

use App\Actions\Sales\GetEventOrders;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Ventas por evento del admin, con todo el detalle (§8, tarea 1.18b): los
 * eventos con ventas, sus órdenes pagadas con el comprador y el detalle de
 * cada orden con su reparto. Nadie más ve quién compró (§12, decisión 22).
 */

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
});

function salesEvent(string $name = 'Media Maratón de Cali'): Event
{
    return Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create(['name' => $name]);
}

/**
 * Fotos listas de un fotógrafo del evento con el dorsal confirmado.
 *
 * @return Collection<int, Photo>
 */
function salesPhotos(Event $event, string $bib, int $count = 1, ?EventPhotographer $enrollment = null): Collection
{
    $enrollment ??= EventPhotographer::factory()->for($event)->create();

    return collect(range(1, $count))->map(function () use ($enrollment, $bib): Photo {
        $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

        return $photo;
    });
}

/**
 * Una orden pagada y registrada en el libro: una foto suelta, o el paquete
 * de un dorsal con las fotos que cubría.
 *
 * @param  list<Photo|string>  $items
 */
function salesOrder(Event $event, array $items, ?User $buyer = null): Order
{
    $order = Order::factory()->for($event)->for($buyer ?? User::factory(), 'buyer')->paid()->create([
        'subtotal' => collect($items)->sum(fn (Photo|string $item): int => $item instanceof Photo ? $event->rules->photo_price : $event->rules->package_price),
    ]);

    foreach ($items as $item) {
        if ($item instanceof Photo) {
            $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => $event->rules->photo_price]);

            continue;
        }

        $package = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => $event->rules->package_price]);
        $package->photos()->attach(BibDetection::query()->where('bib_number', $item)->pluck('photo_id'));
    }

    app(RecordSale::class)->handle($order);

    return $order;
}

test('only the admin sees the sales and the refunds', function (string $role) {
    $user = User::factory()->create()->assignRole([Role::Athlete, ...($role === 'athlete' ? [] : [Role::from($role)])]);
    $order = Order::factory()->paid()->create();
    $payment = Payment::factory()->for($order)->create();

    $this->actingAs($user);
    $this->get(route('admin.sales.index'))->assertForbidden();
    $this->get(route('admin.sales.events.show', $order->event_id))->assertForbidden();
    $this->get(route('admin.orders.show', $order))->assertForbidden();
    $this->get(route('admin.refunds.index'))->assertForbidden();
    $this->post(route('admin.payments.refund', $payment), ['reference' => 'R1', 'refunded_on' => today()->toDateString()])->assertForbidden();
})->with(['athlete', 'photographer', 'organizer']);

test('a guest goes to log in', function () {
    $this->get(route('admin.sales.index'))->assertRedirect(route('login'));
});

test('the sales list shows each event with paid orders and how its money was split', function () {
    $event = salesEvent();
    $photos = salesPhotos($event, '612', 3);
    $first = salesOrder($event, [$photos[0], '612']);
    $second = salesOrder($event, [$photos[1]]);
    Order::factory()->for($event)->create();
    $unsold = salesEvent('Sin ventas');
    Order::factory()->for($unsold)->create(['status' => OrderStatus::Expired]);

    $entries = LedgerEntry::query()->get();
    $collected = $first->subtotal + $second->subtotal;
    $gateway = $first->gateway_fee + $second->gateway_fee;

    $this->actingAs($this->admin)
        ->get(route('admin.sales.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/index')
            ->has('events', 1)
            ->where('events.0.id', $event->id)
            ->where('events.0.name', 'Media Maratón de Cali')
            ->where('events.0.sales.orders', 2)
            ->where('events.0.sales.collected', $collected)
            ->where('events.0.sales.gateway', $gateway)
            ->where('events.0.sales.platform', $entries->where('beneficiary_type.value', 'platform')->sum('amount'))
            ->where('events.0.sales.organizer', $entries->where('beneficiary_type.value', 'organizer')->sum('amount'))
            ->where('events.0.sales.photographers', $entries->where('beneficiary_type.value', 'photographer')->whereNotNull('beneficiary_id')->sum('amount'))
            ->where('events.0.sales.unassigned', $entries->where('beneficiary_type.value', 'photographer')->whereNull('beneficiary_id')->sum('amount'))
            ->where('events.0.sales.pendingRefunds', 0)
            ->where('pendingRefunds', 0));

    // El reparto cuadra con lo cobrado.
    expect($gateway + $entries->sum('amount'))->toBe($collected);
});

test('the event with the latest sale comes first, with its pending refunds', function () {
    $older = salesEvent('Antes');
    $order = salesOrder($older, [salesPhotos($older, '7')->first()]);
    Payment::factory()->for($order)->create(['refund_due_at' => now(), 'surplus_reason' => 'duplicate', 'status' => 'approved']);
    $this->travel(1)->hours();
    $newer = salesEvent('Después');
    salesOrder($newer, [salesPhotos($newer, '8')->first()]);

    $this->actingAs($this->admin)
        ->get(route('admin.sales.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.0.name', 'Después')
            ->where('events.1.name', 'Antes')
            ->where('events.1.sales.pendingRefunds', 1)
            ->where('pendingRefunds', 1));
});

test('Ventas counts only the refunds of paid orders: the others are in Devoluciones', function () {
    $event = salesEvent();
    salesOrder($event, [salesPhotos($event, '7')->first()]);
    $unpaid = Order::factory()->for($event)->create();
    Payment::factory()->for($unpaid)->create(['refund_due_at' => now(), 'surplus_reason' => 'amount', 'status' => 'approved']);

    $this->actingAs($this->admin)
        ->get(route('admin.sales.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.0.sales.pendingRefunds', 0)
            ->where('pendingRefunds', 1));
});

test('the search stays in the links to the next page', function () {
    $event = salesEvent();
    $laura = User::factory()->create(['email' => 'laura@example.com']);
    $photo = salesPhotos($event, '7')->first();
    foreach (range(1, GetEventOrders::PER_PAGE + 1) as $ignored) {
        salesOrder($event, [$photo], $laura);
    }

    $this->actingAs($this->admin)
        ->get(route('admin.sales.events.show', ['event' => $event, 'q' => 'laura']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders', GetEventOrders::PER_PAGE)
            ->where('pagination.nextUrl', fn (string $url) => str_contains($url, 'q=laura') && str_contains($url, 'page=2')));
});

test('the event page lists its paid orders with the buyer, the latest first', function () {
    $event = salesEvent();
    $photos = salesPhotos($event, '612', 2);
    $laura = User::factory()->create(['name' => 'Laura Gómez', 'email' => 'laura@example.com']);
    $first = salesOrder($event, ['612'], $laura);
    $this->travel(1)->minutes();
    $second = salesOrder($event, [$photos[0], $photos[1]]);
    Order::factory()->for($event)->create();
    salesOrder(salesEvent('Otro'), ['9']);

    $this->actingAs($this->admin)
        ->get(route('admin.sales.events.show', $event))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/event')
            ->where('event.id', $event->id)
            ->where('sales.orders', 2)
            ->where('sales.collected', $first->subtotal + $second->subtotal)
            ->has('orders', 2)
            ->where('orders.0.id', $second->id)
            ->where('orders.0.photos', 2)
            ->where('orders.0.packages', 0)
            ->where('orders.1.id', $first->id)
            ->where('orders.1.buyer', ['name' => 'Laura Gómez', 'email' => 'laura@example.com'])
            ->where('orders.1.photos', 0)
            ->where('orders.1.packages', 1)
            ->where('orders.1.refundDue', false));
});

test('the orders of an event are found by email, name, order number or bib', function (string $search, bool $found) {
    $event = salesEvent();
    $laura = User::factory()->create(['name' => 'Laura Gómez', 'email' => 'laura.gomez@example.com']);
    $order = salesOrder($event, ['612'], $laura);
    $other = salesOrder($event, [salesPhotos($event, '77')->first()]);

    $search = str_replace('{order}', (string) $order->id, $search);

    $this->actingAs($this->admin)
        ->get(route('admin.sales.events.show', ['event' => $event, 'q' => $search]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('search', $search)
            ->has('orders', $found ? 1 : 0)
            ->when($found, fn (Assert $page) => $page->where('orders.0.id', $order->id)));

    expect($other->id)->not->toBe($order->id);
})->with([
    'email' => ['LAURA.gomez@', true],
    'name' => ['gómez', true],
    'order number' => ['{order}', true],
    'bib with zeros' => ['0612', true],
    'nobody' => ['pedro', false],
    'a like wildcard is literal' => ['%', false],
]);

test('the order page shows the buyer, every photo and the split of each item', function () {
    $event = salesEvent();
    $enrollment = EventPhotographer::factory()->for($event)->create();
    $enrollment->photographer->photographerProfile->update(['display_name' => 'Foto Laura']);
    $photos = salesPhotos($event, '612', 3, $enrollment);
    $buyer = User::factory()->create(['name' => 'Pedro Pérez', 'email' => 'pedro@example.com', 'phone' => '3001234567']);
    $order = salesOrder($event, [$photos[0], '612'], $buyer);
    $order->forceFill(['buyer_email' => 'pedro.viejo@example.com'])->save();
    [$photo, $package] = $order->items()->orderBy('id')->get()->all();

    $event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();
    app(SettlePackage::class)->handle($package);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/order')
            ->where('event.id', $event->id)
            ->where('order.id', $order->id)
            ->where('order.status', 'paid')
            ->where('order.subtotal', $order->subtotal)
            ->where('order.gatewayFee', $order->gateway_fee)
            ->where('buyer.name', 'Pedro Pérez')
            ->where('buyer.email', 'pedro@example.com')
            ->where('buyer.orderEmail', 'pedro.viejo@example.com')
            ->where('buyer.phone', '3001234567')
            ->has('items', 2)
            ->where('items.0.type', 'photo')
            ->where('items.0.photo.id', $photos[0]->id)
            ->where('items.0.photo.photographer', 'Foto Laura')
            ->has('items.0.entries', 3)
            ->where('items.1.type', 'package')
            ->where('items.1.bib', '612')
            ->has('items.1.coveredPhotos', 3)
            ->where('items.1.snapshot', [['photographer' => 'Foto Laura', 'photos' => 3]])
            ->whereNot('items.1.settledAt', null)
            ->where('items.1.entries', fn (Collection $entries) => $entries->sum('amount') === (int) $package->ledgerEntries()->sum('amount')
                // Repartido: la parte de los fotógrafos ya tiene dueño.
                && $entries->where('role', 'photographer')->every(fn (array $entry) => $entry['beneficiary']['name'] === $enrollment->photographer->name))
            ->where('items.1.entries.0.role', 'platform')
            ->has('payments', 0));
});

test('the order page shows the payment attempts and which one paid it', function () {
    $order = Order::factory()->create();
    $declined = Payment::factory()->for($order)->create(['status' => 'declined', 'transaction_id' => 'tx-1']);
    $paid = Payment::factory()->for($order)->create(['status' => 'approved', 'transaction_id' => 'tx-2', 'method' => 'PSE']);
    $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now(), 'gateway_reference' => 'tx-2'])->save();

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 2)
            ->where('payments.0.id', $declined->id)
            ->where('payments.0.paidOrder', false)
            ->where('payments.0.surplus', null)
            ->where('payments.1.id', $paid->id)
            ->where('payments.1.paidOrder', true)
            ->where('payments.1.method', 'PSE'));
});
