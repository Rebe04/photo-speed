<?php

use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PackageResolution;
use App\Models\BibDetection;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\PurchaseReady;
use App\Policies\OrderPolicy;
use App\Support\Media;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Mis compras (§4.3 y §8, tarea 1.16): el correo de compra, los eventos
 * comprados, la fórmula de acceso (§7) y la descarga del original con una
 * URL temporal, también desde la orden pagada.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    // El disco falso no firma URLs: esta deja ver el archivo y cómo se descarga.
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}?".http_build_query($options),
    );

    $this->event = Event::factory()->published()->create();
    $this->photographer = EventPhotographer::factory()->for($this->event)->create();
    $this->buyer = User::factory()->withoutPassword()->create();
});

/**
 * Una foto lista del evento, con el dorsal confirmado si se da.
 */
function purchasePhoto(EventPhotographer $enrollment, ?string $bib = null): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
    }

    return $photo;
}

/**
 * Una orden del comprador con esos ítems (foto suelta, paquete del dorsal o
 * de la persona), pagada y registrada como en la cola (RecordSale).
 *
 * @param  list<Photo|string|FacePerson>  $items
 */
function purchaseOrder(User $buyer, Event $event, array $items, bool $record = true): Order
{
    $order = Order::factory()->for($event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);

    $order->items()->createMany(array_map(fn (Photo|string|FacePerson $item): array => match (true) {
        $item instanceof Photo => ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => 12000],
        $item instanceof FacePerson => ['type' => OrderItemType::Package, 'face_person_id' => $item->id, 'price' => 40000],
        default => ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => 40000],
    }, $items));

    if ($record) {
        app(RecordSale::class)->handle($order);
    }

    return $order;
}

/**
 * El evento en la página de Mis compras, por su slug.
 *
 * @return array<string, mixed>
 */
function purchasedEvent(User $buyer, Event $event): array
{
    $events = test()->actingAs($buyer)->get(route('purchases.index'))->assertOk()->viewData('page')['props']['events'];

    return collect($events)->firstWhere('slug', $event->slug);
}

test('a paid order emails the buyer a link to the photos once', function () {
    $photo = purchasePhoto($this->photographer);
    $order = purchaseOrder($this->buyer, $this->event, [$photo]);

    app(RecordSale::class)->handle($order);

    Notification::assertSentToTimes($this->buyer, PurchaseReady::class, 1);
    Notification::assertSentTo($this->buyer, PurchaseReady::class, function (PurchaseReady $notice) {
        $mail = $notice->toMail($this->buyer);

        expect($mail->subject)->toBe("Tus fotos de {$this->event->name} están listas");

        // El botón entra sin contraseña a las fotos del evento.
        $this->post($mail->actionUrl)->assertRedirect(route('purchases.show', $this->event->slug));
        $this->assertAuthenticatedAs($this->buyer);

        return true;
    });
});

test('the purchase email tells the package keeps getting photos until the upload closes', function () {
    $order = purchaseOrder($this->buyer, $this->event, ['612']);

    Notification::assertSentTo($this->buyer, PurchaseReady::class, function (PurchaseReady $notice) {
        expect(implode(' ', $notice->toMail($this->buyer)->introLines))->toContain('siguen llegando');

        return true;
    });
});

test('an order that is not paid sends no purchase email', function () {
    $order = purchaseOrder($this->buyer, $this->event, [purchasePhoto($this->photographer)], record: false);
    $order->forceFill(['status' => OrderStatus::Pending])->save();

    app(RecordSale::class)->handle($order);

    Notification::assertNotSentTo($this->buyer, PurchaseReady::class);
});

test('my purchases is for signed in accounts with a verified email', function () {
    $this->get(route('purchases.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('purchases.index'))
        ->assertRedirect(route('verification.notice'));
});

test('my purchases lists the events with purchases, the newest first', function () {
    $older = Event::factory()->published()->create(['event_date' => now()->subMonths(2)]);
    $olderPhotographer = EventPhotographer::factory()->for($older)->create();
    $this->event->forceFill(['event_date' => now()->subWeek()])->save();

    purchaseOrder($this->buyer, $older, [purchasePhoto($olderPhotographer)]);
    purchasePhoto($this->photographer, '612');
    purchasePhoto($this->photographer, '612');
    purchaseOrder($this->buyer, $this->event, ['612']);
    // Lo de otro comprador no aparece.
    purchaseOrder(User::factory()->create(), Event::factory()->published()->create(), ['7']);

    $this->actingAs($this->buyer)
        ->get(route('purchases.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/purchases/index')
            ->has('events', 2)
            ->where('events.0.slug', $this->event->slug)
            ->where('events.0.photoCount', 2)
            ->where('events.0.packageCount', 1)
            ->where('events.0.needsAction', false)
            ->where('events.0.url', route('purchases.show', $this->event->slug))
            ->where('events.1.slug', $older->slug)
            ->where('events.1.photoCount', 1));
});

test('an account without purchases sees an empty list', function () {
    $this->actingAs($this->buyer)
        ->get(route('purchases.index'))
        ->assertInertia(fn (Assert $page) => $page->where('events', []));
});

test('the event page shows every photo the buyer can download and how each package goes', function () {
    $single = purchasePhoto($this->photographer);
    $bibPhotos = [purchasePhoto($this->photographer, '612'), purchasePhoto($this->photographer, '612')];
    $notMine = purchasePhoto($this->photographer, '7');
    purchaseOrder($this->buyer, $this->event, [$single, '612']);

    $this->actingAs($this->buyer)
        ->get(route('purchases.show', $this->event->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/purchases/show')
            ->where('event.slug', $this->event->slug)
            ->has('photos', 3)
            ->where('photos', fn ($photos) => collect($photos)->pluck('id')->sort()->values()->all() === collect([$single->id, ...array_column($bibPhotos, 'id')])->sort()->values()->all())
            ->where('photos.0.downloadUrl', route('purchases.download', $page->toArray()['props']['photos'][0]['id']))
            ->where('photos.0.thumb.width', 600)
            ->where('photos.0.thumb.height', 400)
            ->has('packages', 1)
            ->where('packages.0.bib', '612')
            ->where('packages.0.state', 'collecting')
            ->where('packages.0.photoCount', 2)
            ->where('packages.0.url', null));

    expect($notMine->id)->not->toBeIn(collect(test()->get(route('purchases.show', $this->event->slug))->viewData('page')['props']['photos'])->pluck('id')->all());
});

test('an event without purchases does not exist in my purchases', function () {
    purchaseOrder(User::factory()->create(), $this->event, ['612']);

    $this->actingAs($this->buyer)->get(route('purchases.show', $this->event->slug))->assertNotFound();
});

test('a package says when it is complete, waiting for the buyer, refunded or expired', function () {
    purchasePhoto($this->photographer, '612');
    purchaseOrder($this->buyer, $this->event, ['612', '700', '701', '702']);
    $this->event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();

    Entitlement::query()->where('buyer_id', $this->buyer->id)->get()->each(
        fn (Entitlement $package) => app(SettlePackage::class)->handle($package->orderItem),
    );
    Entitlement::query()->where('bib_number', '701')->sole()->forceFill(['resolution' => PackageResolution::Refund, 'resolved_at' => now(), 'refund_amount' => 34000])->save();
    Entitlement::query()->where('bib_number', '702')->sole()->forceFill(['resolution' => PackageResolution::Expired, 'resolved_at' => now()])->save();
    $empty = Entitlement::query()->where('bib_number', '700')->sole();

    expect(purchasedEvent($this->buyer, $this->event)['needsAction'])->toBeTrue();

    $this->get(route('purchases.show', $this->event->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('packages.0.state', 'complete')
            ->where('packages.0.photoCount', 1)
            ->where('packages.1.state', 'empty')
            ->where('packages.1.url', route('packages.show', $empty))
            ->where('packages.2.state', 'refunded')
            ->where('packages.2.refundAmount', 34000)
            ->where('packages.3.state', 'expired'));
});

test('the buyer downloads the original of a photo they bought', function () {
    $photo = purchasePhoto($this->photographer);
    purchaseOrder($this->buyer, $this->event, [$photo]);

    $url = $this->actingAs($this->buyer)
        ->get(route('purchases.download', $photo))
        ->assertRedirect()
        ->headers->get('Location');

    expect($url)->toStartWith("https://media.test/{$photo->original_path}?")
        ->and(urldecode($url))->toContain("ResponseContentDisposition=attachment; filename=\"{$this->event->slug}-{$photo->id}.jpg\"");
});

test('the access formula decides what a package downloads', function (Closure $setup, bool $allowed) {
    $photo = purchasePhoto($this->photographer);
    $setup($this, $photo);

    $response = $this->actingAs($this->buyer)->get(route('purchases.download', $photo));

    $allowed ? $response->assertRedirect() : $response->assertNotFound();
})->with([
    'its bib is confirmed in the photo' => [function ($test, Photo $photo) {
        BibDetection::factory()->for($photo)->create(['bib_number' => '612']);
        purchaseOrder($test->buyer, $test->event, ['612']);
    }, true],
    'its bib is only suggested' => [function ($test, Photo $photo) {
        BibDetection::factory()->for($photo)->suggested()->create(['bib_number' => '612']);
        purchaseOrder($test->buyer, $test->event, ['612']);
    }, false],
    'another bib' => [function ($test, Photo $photo) {
        BibDetection::factory()->for($photo)->create(['bib_number' => '7']);
        purchaseOrder($test->buyer, $test->event, ['612']);
    }, false],
    'its person has a face in the photo' => [function ($test, Photo $photo) {
        $person = FacePerson::factory()->for($test->event)->create();
        FaceDetection::factory()->for($photo)->for($person, 'person')->create();
        purchaseOrder($test->buyer, $test->event, [$person]);
    }, true],
    'its person has a bib confirmed in the photo' => [function ($test, Photo $photo) {
        BibDetection::factory()->for($photo)->create(['bib_number' => '612']);
        purchaseOrder($test->buyer, $test->event, [FacePerson::factory()->for($test->event)->create(['bib_number' => '612'])]);
    }, true],
    'the same bib in another event' => [function ($test, Photo $photo) {
        BibDetection::factory()->for($photo)->create(['bib_number' => '612']);
        purchaseOrder($test->buyer, Event::factory()->published()->create(), ['612']);
    }, false],
    'a single photo hidden after the sale' => [function ($test, Photo $photo) {
        purchaseOrder($test->buyer, $test->event, [$photo]);
        $photo->forceFill(['status' => 'hidden'])->save();
    }, true],
    'the photo was copied to the package' => [function ($test, Photo $photo) {
        purchaseOrder($test->buyer, $test->event, ['612']);
        Entitlement::query()->where('buyer_id', $test->buyer->id)->sole()->photos()->attach($photo);
    }, true],
    'the package was refunded' => [function ($test, Photo $photo) {
        BibDetection::factory()->for($photo)->create(['bib_number' => '612']);
        purchaseOrder($test->buyer, $test->event, ['612']);
        Entitlement::query()->where('buyer_id', $test->buyer->id)->sole()->forceFill(['resolution' => PackageResolution::Refund, 'refund_amount' => 34000])->save();
    }, false],
    'the order was refunded' => [function ($test, Photo $photo) {
        purchaseOrder($test->buyer, $test->event, [$photo])->forceFill(['status' => OrderStatus::Refunded])->save();
    }, false],
    'another buyer bought it' => [function ($test, Photo $photo) {
        purchaseOrder(User::factory()->create(), $test->event, [$photo]);
    }, false],
    'nobody bought it' => [fn () => null, false],
]);

test('a package left without photos past its deadline shows as expired, not as waiting', function () {
    purchaseOrder($this->buyer, $this->event, ['700']);
    $this->event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();
    app(SettlePackage::class)->handle(Entitlement::query()->sole()->orderItem);

    $this->travel((int) config('photospeed.empty_package_days') + 1)->days();

    expect(purchasedEvent($this->buyer, $this->event)['needsAction'])->toBeFalse();
    $this->get(route('purchases.show', $this->event->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('packages.0.state', 'expired')
            ->where('packages.0.url', null));
});

test('a package does not download a photo that is not ready', function () {
    $photo = purchasePhoto($this->photographer, '612');
    purchaseOrder($this->buyer, $this->event, ['612']);
    $photo->forceFill(['status' => 'hidden'])->save();

    $this->actingAs($this->buyer)->get(route('purchases.download', $photo))->assertNotFound();
});

test('downloads need a signed in account', function () {
    $photo = purchasePhoto($this->photographer);
    purchaseOrder($this->buyer, $this->event, [$photo]);

    $this->get(route('purchases.download', $photo))->assertRedirect(route('login'));
});

test('the paid order shows its photos to download in the browser that created it', function () {
    $single = purchasePhoto($this->photographer);
    $bibPhoto = purchasePhoto($this->photographer, '612');
    $other = purchasePhoto($this->photographer);
    // Otra orden del mismo comprador: no sale en esta.
    purchaseOrder($this->buyer, $this->event, [$other]);
    $order = purchaseOrder($this->buyer, $this->event, [$single, '612']);

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('purchase.ready', true)
            ->where('purchase.isBuyer', false)
            ->has('purchase.photos', 2)
            ->where('purchase.photos.0.downloadUrl', route('orders.download', [$order, $page->toArray()['props']['purchase']['photos'][0]['id']]))
            ->has('purchase.packages', 1));

    $this->get(route('orders.download', [$order, $bibPhoto]))->assertRedirect();
    $this->get(route('orders.download', [$order, $other]))->assertNotFound();
    $this->assertGuest();
});

test('the order downloads are only for who can see the order', function () {
    $photo = purchasePhoto($this->photographer);
    $order = purchaseOrder($this->buyer, $this->event, [$photo]);

    $this->get(route('orders.download', [$order, $photo]))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('orders.download', [$order, $photo]))->assertNotFound();
    $this->actingAs($this->buyer)->get(route('orders.download', [$order, $photo]))->assertRedirect();
});

test('a refunded order has nothing to download from its page', function () {
    $photo = purchasePhoto($this->photographer);
    $order = purchaseOrder($this->buyer, $this->event, [$photo]);
    $order->forceFill(['status' => OrderStatus::Refunded])->save();

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->get(route('orders.download', [$order, $photo]))
        ->assertNotFound();
});

test('the paid order waits while its photos are prepared', function () {
    $order = purchaseOrder($this->buyer, $this->event, [purchasePhoto($this->photographer)], record: false);

    $this->actingAs($this->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('purchase.ready', false)
            ->where('purchase.isBuyer', true)
            ->where('purchase.photos', []));
});

test('an unpaid order has nothing to download', function () {
    $photo = purchasePhoto($this->photographer);
    $order = purchaseOrder($this->buyer, $this->event, [$photo], record: false);
    $order->forceFill(['status' => OrderStatus::Pending])->save();

    $this->actingAs($this->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('purchase', null));
    $this->get(route('orders.download', [$order, $photo]))->assertNotFound();
});
