<?php

use App\Actions\Sales\RecordSale;
use App\Enums\OrderItemType;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PhotoDownload;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Support\Media;
use App\Support\OrganizerOrders;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Entregar las fotos desde la orden y verlas en grande (tarea 1.30): el
 * admin y el organizador bajan las fotos de una orden pagada para
 * mandárselas al comprador, por ejemplo por WhatsApp, y eso cuenta como
 * descargada (retracto, 1.19c). El organizador abre la orden con su número
 * y el correo del comprador, y nunca ve quién compró (§12, decisión 22).
 * Verlas en grande es la vista previa con marca de agua: no cuenta.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}?".http_build_query($options),
    );

    $this->event = Event::factory()->published()->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
    $this->buyer = User::factory()->withoutPassword()->create(['email' => 'mariajo@example.com']);
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
});

function deliveryPhoto(EventPhotographer $enrollment): Photo
{
    return Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
}

/**
 * Una orden pagada de fotos sueltas, registrada como en la cola (RecordSale).
 *
 * @param  list<Photo>  $photos
 */
function deliveryOrder(Event $event, User $buyer, array $photos): Order
{
    $order = Order::factory()->for($event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);
    $order->items()->createMany(array_map(fn (Photo $photo): array => [
        'type' => OrderItemType::Photo,
        'photo_id' => $photo->id,
        'price' => 15000,
    ], $photos));

    app(RecordSale::class)->handle($order);

    return $order;
}

test('the admin order lists the photos to deliver, each one big with its watermark', function () {
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/order')
            ->where('delivery.ready', true)
            ->has('delivery.photos', 1)
            ->where('delivery.photos.0.id', $photo->id)
            ->where('delivery.photos.0.downloadUrl', route('admin.orders.photos.download', [$order, $photo]))
            ->where('delivery.photos.0.view.id', $photo->id)
            ->where('delivery.photos.0.view.image.src', fn (string $src) => str_contains($src, (string) $photo->preview_path) && ! str_contains($src, 'originals'))
            ->where('items.0.photo.view.id', $photo->id));

    // Verla no cuenta como descarga.
    expect(PhotoDownload::query()->count())->toBe(0);
});

test('an unpaid order has nothing to deliver', function () {
    $order = Order::factory()->for($this->event)->create(['buyer_id' => $this->buyer->id, 'buyer_email' => $this->buyer->email]);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('delivery', null));
});

test('the admin downloads a photo of the order and it counts as downloaded', function () {
    Log::spy();
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);

    $url = $this->actingAs($this->admin)
        ->get(route('admin.orders.photos.download', [$order, $photo]))
        ->assertRedirect()
        ->headers->get('Location');

    expect($url)->toStartWith("https://media.test/{$photo->original_path}?")
        ->and(urldecode($url))->toContain("filename=\"{$this->event->slug}-{$photo->id}.jpg\"")
        // Con una descarga, la orden ya no se puede deshacer (WithdrawOrder).
        ->and(PhotoDownload::query()->where('order_id', $order->id)->where('photo_id', $photo->id)->exists())->toBeTrue();

    Log::shouldHaveReceived('notice')->with('Staff downloaded a purchased photo to deliver it.', [
        'staff_id' => $this->admin->id,
        'role' => 'admin',
        'order_id' => $order->id,
        'photo_id' => $photo->id,
    ]);
});

test('the admin only delivers what the order paid for', function () {
    $photo = deliveryPhoto($this->enrollment);
    $other = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);
    $unpaid = Order::factory()->for($this->event)->create(['buyer_id' => $this->buyer->id, 'buyer_email' => $this->buyer->email]);
    $unpaid->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $other->id, 'price' => 15000]);

    $this->actingAs($this->admin)->get(route('admin.orders.photos.download', [$order, $other]))->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.orders.photos.download', [$unpaid, $other]))->assertNotFound();

    expect(PhotoDownload::query()->count())->toBe(0);
});

test('only the admin delivers from the admin panel', function () {
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);

    $this->actingAs($this->event->organizer)->get(route('admin.orders.photos.download', [$order, $photo]))->assertForbidden();
    $this->actingAs($this->buyer)->get(route('admin.orders.photos.download', [$order, $photo]))->assertForbidden();

    expect(PhotoDownload::query()->count())->toBe(0);
});

test('the organizer opens a paid order of the event with its number and the buyer email', function () {
    Log::spy();
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);
    $organizer = $this->event->organizer;

    $this->actingAs($organizer)
        ->post(route('organizer.events.orders.lookup', $this->event), ['order' => $order->id, 'email' => ' MariaJo@Example.com '])
        ->assertRedirect(route('organizer.events.orders.show', [$this->event, $order]));

    $this->actingAs($organizer)
        ->get(route('organizer.events.orders.show', [$this->event, $order]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/order')
            ->where('order.id', $order->id)
            ->where('delivery.ready', true)
            ->has('delivery.photos', 1)
            ->where('delivery.photos.0.downloadUrl', route('organizer.events.orders.photos.download', [$this->event, $order, $photo]))
            ->where('delivery.photos.0.view.id', $photo->id)
            // Nada del comprador ni de lo que pagó (§12, decisión 22).
            ->missing('buyer')
            ->missing('order.subtotal')
            ->missing('order.buyerEmail'));

    Log::shouldHaveReceived('notice')->with('Organizer opened an order to deliver its photos.', [
        'organizer_id' => $organizer->id,
        'event_id' => $this->event->id,
        'order_id' => $order->id,
    ]);
});

test('the email the account has today also opens the order', function () {
    $order = deliveryOrder($this->event, $this->buyer, [deliveryPhoto($this->enrollment)]);
    // El superadmin corrigió el correo después de la compra (1.26).
    $this->buyer->update(['email' => 'corregido@example.com']);

    $this->actingAs($this->event->organizer)
        ->post(route('organizer.events.orders.lookup', $this->event), ['order' => $order->id, 'email' => 'corregido@example.com'])
        ->assertRedirect(route('organizer.events.orders.show', [$this->event, $order]));
});

test('the organizer needs the number and the email of a paid order of the event', function (Closure $setup) {
    [$orderId, $email] = $setup->call($this);

    $this->actingAs($this->event->organizer)
        ->from(route('organizer.events.sales.index', $this->event))
        ->post(route('organizer.events.orders.lookup', $this->event), ['order' => $orderId, 'email' => $email])
        ->assertRedirect(route('organizer.events.sales.index', $this->event))
        ->assertSessionHasErrors(['order' => 'No hay una orden pagada de este evento con ese número y correo.']);

    expect(session(OrganizerOrders::SESSION_KEY, []))->toBe([]);
})->with([
    'another email' => [fn () => [deliveryOrder($this->event, $this->buyer, [deliveryPhoto($this->enrollment)])->id, 'otra@example.com']],
    'an order of another event' => [function () {
        $event = Event::factory()->published()->create();
        $order = deliveryOrder($event, $this->buyer, [deliveryPhoto(EventPhotographer::factory()->for($event)->create())]);

        return [$order->id, $this->buyer->email];
    }],
    'an unpaid order' => [fn () => [Order::factory()->for($this->event)->create(['buyer_id' => $this->buyer->id, 'buyer_email' => $this->buyer->email])->id, $this->buyer->email]],
    'an order that does not exist' => [fn () => [999999, 'mariajo@example.com']],
]);

test('the organizer does not see an order it did not open', function () {
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);

    $this->actingAs($this->event->organizer)->get(route('organizer.events.orders.show', [$this->event, $order]))->assertNotFound();
    $this->actingAs($this->event->organizer)->get(route('organizer.events.orders.photos.download', [$this->event, $order, $photo]))->assertNotFound();

    expect(PhotoDownload::query()->count())->toBe(0);
});

test('another organizer cannot open or see the order', function () {
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);
    $other = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);

    $this->actingAs($other)
        ->post(route('organizer.events.orders.lookup', $this->event), ['order' => $order->id, 'email' => $this->buyer->email])
        ->assertForbidden();

    // Aunque la orden estuviera en su sesión, no es de su evento.
    $this->actingAs($other)
        ->withSession([OrganizerOrders::SESSION_KEY => [$order->id]])
        ->get(route('organizer.events.orders.show', [$this->event, $order]))
        ->assertNotFound();
});

test('the order has to be of the event in the address', function () {
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);
    $own = Event::factory()->published()->create(['organizer_id' => $this->event->organizer_id]);

    $this->actingAs($this->event->organizer)
        ->withSession([OrganizerOrders::SESSION_KEY => [$order->id]])
        ->get(route('organizer.events.orders.show', [$own, $order]))
        ->assertNotFound();
});

test('the organizer downloads a photo of the order it opened and it counts as downloaded', function () {
    Log::spy();
    $photo = deliveryPhoto($this->enrollment);
    $other = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);
    $organizer = $this->event->organizer;

    $this->actingAs($organizer)
        ->post(route('organizer.events.orders.lookup', $this->event), ['order' => $order->id, 'email' => $this->buyer->email]);

    $this->actingAs($organizer)
        ->get(route('organizer.events.orders.photos.download', [$this->event, $order, $photo]))
        ->assertRedirect();
    // Solo lo que se pagó en ella.
    $this->actingAs($organizer)
        ->get(route('organizer.events.orders.photos.download', [$this->event, $order, $other]))
        ->assertNotFound();

    expect(PhotoDownload::query()->pluck('photo_id')->all())->toBe([$photo->id]);

    Log::shouldHaveReceived('notice')->with('Staff downloaded a purchased photo to deliver it.', [
        'staff_id' => $organizer->id,
        'role' => 'organizer',
        'order_id' => $order->id,
        'photo_id' => $photo->id,
    ]);
});

test('opening orders has a limit of attempts', function () {
    $organizer = $this->event->organizer;

    foreach (range(1, 10) as $attempt) {
        $this->actingAs($organizer)
            ->post(route('organizer.events.orders.lookup', $this->event), ['order' => $attempt, 'email' => 'nadie@example.com'])
            ->assertSessionHasErrors('order');
    }

    $this->actingAs($organizer)
        ->post(route('organizer.events.orders.lookup', $this->event), ['order' => 11, 'email' => 'nadie@example.com'])
        ->assertTooManyRequests();
});

test('the buyer sees each photo of the paid order big with its watermark', function () {
    $photo = deliveryPhoto($this->enrollment);
    $order = deliveryOrder($this->event, $this->buyer, [$photo]);

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('purchase.photos.0.view.id', $photo->id)
            ->where('purchase.photos.0.view.image.src', fn (string $src) => ! str_contains($src, 'originals')));

    expect(PhotoDownload::query()->count())->toBe(0);
});

test('the photographer sees big only the photos it sold', function () {
    $photo = deliveryPhoto($this->enrollment);
    deliveryPhoto($this->enrollment);
    deliveryOrder($this->event, $this->buyer, [$photo]);

    $this->actingAs($this->enrollment->photographer)
        ->get(route('photographer.sales.photos'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('photos', 1)
            ->where('photos.0.id', $photo->id)
            ->where('photos.0.view.id', $photo->id));
});
