<?php

use App\Actions\Sales\RecordSale;
use App\Enums\OrderItemType;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Policies\OrderPolicy;
use App\Support\GuestOrders;
use App\Support\InAppBrowser;
use App\Support\LoginLink;
use App\Support\Media;
use App\Support\OrderHandoff;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Compras desde el navegador de Facebook o Instagram (tarea 1.29). Pasó con
 * la orden 34: la compradora compró y tocó «Descargar» dentro de Facebook,
 * que no guarda archivos, y la orden sin cuenta solo la recordaba ese
 * navegador. Se reconoce el navegador, la orden pagada se abre en Chrome o
 * Safari con un enlace firmado, y el log dice si se abrió el enlace del
 * correo y si se descargó.
 */

/** El navegador de la orden 34, tal como lo guardó Wompi. */
const FACEBOOK_ANDROID = 'Mozilla/5.0 (Linux; Android 16; SM-S721B Build/BP4A.251205.006) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/157.0.8103.34 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/586.0.0.52.53;IABMV/1;]';

const CHROME_ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}",
    );

    $this->event = Event::factory()->published()->create();
    $this->buyer = User::factory()->withoutPassword()->create();
});

function inAppOrder(Event $event, User $buyer): Order
{
    $photo = Photo::factory()->uploadedBy(EventPhotographer::factory()->for($event)->create())->ready()->create(['faces_indexed_at' => now()]);
    $order = Order::factory()->for($event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);
    $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 15000]);
    app(RecordSale::class)->handle($order);

    return $order;
}

test('it recognizes the browsers inside the apps', function (string $userAgent, ?array $expected) {
    expect(InAppBrowser::detect($userAgent))->toBe($expected);
})->with([
    'facebook on android (order 34)' => [FACEBOOK_ANDROID, ['app' => 'facebook', 'os' => 'android']],
    'facebook on iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0.0.40.97;FBDV/iPhone15,2;FBMD/iPhone;FBSN/iOS;FBSV/17.5;FBLC/es_LA]', ['app' => 'facebook', 'os' => 'ios']],
    'instagram on android' => ['Mozilla/5.0 (Linux; Android 14; SM-A546E Build/UP1A.231005.007; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.6778.135 Mobile Safari/537.36 Instagram 361.0.0.46.88 Android (34/14; 450dpi; 1080x2340; samsung; SM-A546E; a54x; s5e8835; es_CO; 674675155)', ['app' => 'instagram', 'os' => 'android']],
    'instagram on iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 340.0.0.22.109 (iPhone15,2; iOS 17_5; es_CO; es; scale=3.00; 1179x2556; 619461904)', ['app' => 'instagram', 'os' => 'ios']],
    'messenger on android' => ['Mozilla/5.0 (Linux; Android 13; moto g54 5G) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.230 Mobile Safari/537.36 [FB_IAB/Orca-Android;FBAV/440.0.0.30.110;]', ['app' => 'messenger', 'os' => 'android']],
    'tiktok on android' => ['Mozilla/5.0 (Linux; Android 12; SM-A125M) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/119.0.6045.193 Mobile Safari/537.36 trill_340401 JsSdk/1.0 NetType/WIFI Channel/googleplay AppName/musical_ly app_version/34.4.1 ByteLocale/es BytedanceWebview/d8a21c6', ['app' => 'tiktok', 'os' => 'android']],
    'chrome on android' => [CHROME_ANDROID, null],
    'safari on iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', null],
    'empty' => ['', null],
]);

test('every page knows if it is open inside an app', function () {
    $this->withHeader('User-Agent', FACEBOOK_ANDROID)
        ->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('inAppBrowser', ['app' => 'facebook', 'os' => 'android']));

    $this->withHeader('User-Agent', CHROME_ANDROID)
        ->get(route('events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('inAppBrowser', null));
});

test('the paid order opened inside facebook brings the link to open it in chrome', function () {
    $order = inAppOrder($this->event, $this->buyer);

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->withHeader('User-Agent', FACEBOOK_ANDROID)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('purchase.handoffUrl', fn (string $url) => str_starts_with($url, route('orders.handoff', $order).'?expires=')));

    // En Chrome no hace falta.
    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->withHeader('User-Agent', CHROME_ANDROID)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('purchase.handoffUrl', null));
});

test('the link leaves the order remembered in the other browser, without signing in', function () {
    Log::spy();
    $order = inAppOrder($this->event, $this->buyer);
    $url = OrderHandoff::url($order);

    // Otro navegador: sin la sesión ni la cookie de la orden.
    $this->get(route('orders.show', $order))->assertNotFound();

    $this->withHeader('User-Agent', CHROME_ANDROID)
        ->get($url)
        ->assertRedirect(route('orders.show', $order))
        ->assertCookie(GuestOrders::COOKIE);

    $this->get(route('orders.show', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('purchase.ready', true));
    $this->assertGuest();

    Log::shouldHaveReceived('info')->with('Order opened in another browser.', ['order_id' => $order->id, 'in_app' => null]);
});

test('the link expires and only works signed', function () {
    $order = inAppOrder($this->event, $this->buyer);
    $url = OrderHandoff::url($order);

    $this->get($url.'0')->assertForbidden();
    $this->get(route('orders.handoff', $order))->assertForbidden();

    $this->travel((int) config('photospeed.order_handoff_minutes') + 1)->minutes();
    $this->get($url)->assertForbidden();
});

test('the link only opens a paid order', function () {
    $order = Order::factory()->for($this->event)->create(['buyer_id' => $this->buyer->id, 'buyer_email' => $this->buyer->email]);

    $this->get(OrderHandoff::url($order))->assertNotFound();
});

test('the log says when the purchase email link is opened and used', function () {
    Log::spy();
    $link = LoginLink::purchase($this->buyer, $this->event);

    $this->withHeader('User-Agent', FACEBOOK_ANDROID)->get($link)->assertOk();

    Log::shouldHaveReceived('info')->with('Login link opened.', [
        'user_id' => $this->buyer->id,
        'state' => 'ready',
        'in_app' => 'facebook',
    ]);

    $this->withHeader('User-Agent', CHROME_ANDROID)->post($link)->assertRedirect();
    $this->assertAuthenticatedAs($this->buyer);

    Log::shouldHaveReceived('info')->with('Login link used.', [
        'user_id' => $this->buyer->id,
        'state' => 'ready',
        'signed_in' => true,
        'in_app' => null,
    ]);
});

test('the log says when a purchased photo is downloaded and from where', function () {
    Log::spy();
    $order = inAppOrder($this->event, $this->buyer);
    $photo = $order->items()->first()->photo;

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->withHeader('User-Agent', FACEBOOK_ANDROID)
        ->get(route('orders.download', [$order, $photo]))
        ->assertRedirect();

    Log::shouldHaveReceived('info')->with('Purchased photo downloaded.', [
        'buyer_id' => $this->buyer->id,
        'photo_id' => $photo->id,
        'in_app' => 'facebook',
    ]);
});
