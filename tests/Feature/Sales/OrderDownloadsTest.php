<?php

use App\Actions\Sales\RecordSale;
use App\Enums\DownloadSource;
use App\Enums\OrderItemType;
use App\Enums\Role;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PhotoDownload;
use App\Models\PhotoDownloadEvent;
use App\Models\User;
use App\Support\Media;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Qué descargó el comprador de una orden y cuándo, en la orden del admin:
 * cada descarga queda con la hora y el dispositivo en categorías, sin IP ni
 * el User-Agent completo. Las del admin o el organizador al entregarlas
 * (1.30) quedan aparte: no dicen que el comprador las bajó.
 */

const DOWNLOADS_IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
const DOWNLOADS_ANDROID_INSTAGRAM = 'Mozilla/5.0 (Linux; Android 14; SM-A546E Build/UP1A.231005.007; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.6778.39 Mobile Safari/537.36 Instagram 357.0.0.25.101 Android';

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}",
    );

    $this->event = Event::factory()->published()->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
    $this->buyer = User::factory()->create();
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
});

function downloadsPhoto(EventPhotographer $enrollment): Photo
{
    return Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
}

/**
 * @param  list<Photo>  $photos
 */
function downloadsOrder(Event $event, User $buyer, array $photos): Order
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

test('each download of the buyer is recorded with the time and the device, without the ip', function () {
    $photo = downloadsPhoto($this->enrollment);
    $order = downloadsOrder($this->event, $this->buyer, [$photo]);

    $this->actingAs($this->buyer)
        ->withHeader('User-Agent', DOWNLOADS_IPHONE_SAFARI)
        ->get(route('purchases.download', $photo))
        ->assertRedirect();
    $this->actingAs($this->buyer)
        ->withHeader('User-Agent', DOWNLOADS_ANDROID_INSTAGRAM)
        ->get(route('orders.download', [$order, $photo]))
        ->assertRedirect();

    $events = PhotoDownloadEvent::query()->orderBy('id')->get();

    expect($events)->toHaveCount(2)
        ->and($events->pluck('order_id')->unique()->all())->toBe([$order->id])
        ->and($events->pluck('source')->all())->toBe([DownloadSource::Photo, DownloadSource::Photo])
        ->and($events[0]->only(['device', 'os', 'browser', 'app']))->toBe(['device' => 'phone', 'os' => 'ios', 'browser' => 'safari', 'app' => null])
        ->and($events[1]->only(['device', 'os', 'browser', 'app']))->toBe(['device' => 'phone', 'os' => 'android', 'browser' => 'chrome', 'app' => 'instagram'])
        // Para el retracto sigue contando solo la primera.
        ->and(PhotoDownload::query()->count())->toBe(1)
        // Ni la IP ni el User-Agent se guardan.
        ->and(Schema::getColumnListing('photo_download_events'))->not->toContain('ip', 'ip_address', 'user_agent');
});

test('the admin order shows the last download of the buyer and which photos it downloaded', function () {
    $downloaded = downloadsPhoto($this->enrollment);
    $pending = downloadsPhoto($this->enrollment);
    $order = downloadsOrder($this->event, $this->buyer, [$downloaded, $pending]);

    $this->travelTo(now()->setDate(2026, 12, 14)->setTime(19, 30));
    $this->actingAs($this->buyer)->withHeader('User-Agent', DOWNLOADS_IPHONE_SAFARI)->get(route('purchases.download', $downloaded));
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(8, 5));
    $this->actingAs($this->buyer)->withHeader('User-Agent', DOWNLOADS_ANDROID_INSTAGRAM)->get(route('purchases.download', $downloaded));

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/order')
            ->where('downloads.last.at', fn (string $at) => str_starts_with($at, '2026-12-15T08:05'))
            ->where('downloads.last.source', 'photo')
            ->where('downloads.last.device', 'phone')
            ->where('downloads.last.os', 'android')
            ->where('downloads.last.app', 'instagram')
            ->where('downloads.legacyFirstAt', null)
            ->where('downloads.downloadedPhotos', 1)
            ->where("downloads.photos.{$downloaded->id}.status", 'buyer')
            ->where("downloads.photos.{$downloaded->id}.count", 2)
            ->where("downloads.photos.{$downloaded->id}.at", fn (string $at) => str_starts_with($at, '2026-12-15T08:05'))
            ->missing("downloads.photos.{$pending->id}"));
});

test('an order without downloads says so', function () {
    $order = downloadsOrder($this->event, $this->buyer, [downloadsPhoto($this->enrollment)]);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('downloads.last', null)
            ->where('downloads.legacyFirstAt', null)
            ->where('downloads.downloadedPhotos', 0)
            ->where('downloads.photos', []));
});

test('a photo the admin delivered does not count as downloaded by the buyer', function () {
    $photo = downloadsPhoto($this->enrollment);
    $order = downloadsOrder($this->event, $this->buyer, [$photo]);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.photos.download', [$order, $photo]))
        ->assertRedirect();

    expect(PhotoDownloadEvent::query()->sole()->source)->toBe(DownloadSource::Staff);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('downloads.last', null)
            ->where('downloads.legacyFirstAt', null)
            ->where('downloads.downloadedPhotos', 0)
            ->where("downloads.photos.{$photo->id}.status", 'staff'));
});

test('a download from before the record only has the first time, without the device', function () {
    $photo = downloadsPhoto($this->enrollment);
    $order = downloadsOrder($this->event, $this->buyer, [$photo]);
    $this->travelTo(now()->setDate(2026, 12, 13)->setTime(22, 48));
    PhotoDownload::query()->create(['order_id' => $order->id, 'photo_id' => $photo->id]);
    $this->travelBack();

    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('downloads.last', null)
            ->where('downloads.legacyFirstAt', fn (string $at) => str_starts_with($at, '2026-12-13T22:48'))
            ->where('downloads.downloadedPhotos', 1)
            ->where("downloads.photos.{$photo->id}.status", 'legacy')
            ->where("downloads.photos.{$photo->id}.count", 0));
});
