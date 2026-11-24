<?php

use App\Actions\LinkPage\RecordLinkPageHit;
use App\Enums\EventStatus;
use App\Enums\LinkIcon;
use App\Enums\LinkPageHitKind;
use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LinkPageHit;
use App\Models\LinkPageLink;
use App\Models\Photo;
use App\Models\PlatformSetting;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * La página de enlaces y el QR de los pendones (docs/ESPECIFICACION.md §8,
 * tarea 1.31).
 */

const BROWSER = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36';

function hits(LinkPageHitKind $kind): int
{
    return LinkPageHit::query()->where('kind', $kind)->count();
}

test('/qr counts a scan and goes to the link page, whatever it carries', function () {
    $this->withHeader('User-Agent', BROWSER)
        ->get('/qr?utm_source=pendon')
        ->assertRedirect(route('links.show', ['origen' => 'qr']))
        ->assertCookie(RecordLinkPageHit::COOKIE);

    expect(hits(LinkPageHitKind::Scan))->toBe(1)
        ->and(LinkPageHit::query()->first()->label)->toBeNull();
});

// El cliente de pruebas no lleva las cookies de una respuesta a la siguiente:
// la del navegador se simula con withCookie.
test('arriving from /qr does not count a visit too', function () {
    $this->withHeader('User-Agent', BROWSER)->get('/qr')->assertCookie(RecordLinkPageHit::COOKIE);

    $this->withHeader('User-Agent', BROWSER)
        ->withCookie(RecordLinkPageHit::COOKIE, '1')
        ->get('/enlaces')
        ->assertOk();

    expect(hits(LinkPageHitKind::Scan))->toBe(1)
        ->and(hits(LinkPageHitKind::Visit))->toBe(0);
});

// Pasó en producción: el lector de QR abre /qr con sus propias cookies y el
// navegador abre /enlaces sin ellas. La marca va en la URL.
test('arriving from /qr in another app, without the cookie, does not count a visit', function () {
    $this->withHeader('User-Agent', BROWSER)->get('/enlaces?origen=qr')->assertOk();

    expect(hits(LinkPageHitKind::Visit))->toBe(0);
});

test('a direct visit counts once per browser every 30 minutes', function () {
    $this->withHeader('User-Agent', BROWSER)
        ->get('/enlaces')
        ->assertOk()
        ->assertCookie(RecordLinkPageHit::COOKIE)
        ->assertCookieNotExpired(RecordLinkPageHit::COOKIE);

    // Otro navegador, sin la cookie, cuenta.
    $this->withHeader('User-Agent', BROWSER)->get('/enlaces')->assertOk();
    expect(hits(LinkPageHitKind::Visit))->toBe(2);

    // El mismo navegador antes de la media hora, con la cookie, no.
    $this->withHeader('User-Agent', BROWSER)
        ->withCookie(RecordLinkPageHit::COOKIE, '1')
        ->get('/enlaces')
        ->assertOk();
    expect(hits(LinkPageHitKind::Visit))->toBe(2);
});

test('a repeated scan within 30 minutes does not count again', function () {
    $this->withHeader('User-Agent', BROWSER)
        ->withCookie(RecordLinkPageHit::COOKIE, '1')
        ->get('/qr')
        ->assertRedirect(route('links.show', ['origen' => 'qr']));

    expect(hits(LinkPageHitKind::Scan))->toBe(0);
});

test('link preview robots do not count', function (string $userAgent) {
    $this->withHeader('User-Agent', $userAgent)->get('/qr')->assertRedirect();
    $this->withHeader('User-Agent', $userAgent)->get('/enlaces')->assertOk();

    expect(LinkPageHit::query()->count())->toBe(0);
})->with([
    'WhatsApp' => 'WhatsApp/2.23.20.0 A',
    'Facebook' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
    'Google' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'Telegram' => 'TelegramBot (like TwitterBot)',
    'empty' => '',
]);

test('a HEAD request does not count', function () {
    $this->withHeader('User-Agent', BROWSER)->call('HEAD', '/qr');

    expect(LinkPageHit::query()->count())->toBe(0);
});

test('the page shows the most recent public events, then the active links in order', function () {
    PlatformSetting::current()->update(['link_page_event_count' => 2, 'link_page_tagline' => 'Tus fotos del evento']);

    Event::factory()->published()->create(['name' => 'Ruta vieja', 'event_date' => '2026-10-01']);
    $withPhotos = Event::factory()->published()->create(['name' => 'Festival', 'event_date' => '2026-11-15', 'status' => EventStatus::Selling]);
    $upcoming = Event::factory()->published()->create(['name' => 'Carrera nueva', 'event_date' => '2026-12-01']);
    Event::factory()->create(['name' => 'Borrador', 'event_date' => '2026-12-20']);

    $enrollment = EventPhotographer::factory()->create(['event_id' => $withPhotos->id]);
    Photo::factory()->count(3)->ready()->uploadedBy($enrollment)->create();
    Photo::factory()->ready()->uploadedBy($enrollment)->create(['status' => PhotoStatus::Hidden]);

    $second = LinkPageLink::factory()->create(['title' => 'Instagram', 'icon' => LinkIcon::Instagram, 'position' => 1]);
    $first = LinkPageLink::factory()->create(['title' => 'Inscríbete', 'position' => 0]);
    LinkPageLink::factory()->inactive()->create(['title' => 'Apagado', 'position' => 2]);

    $this->get('/enlaces')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/links')
            ->where('tagline', 'Tus fotos del evento')
            ->has('events', 2)
            ->where('events.0.name', 'Carrera nueva')
            ->where('events.0.photoCount', 0)
            ->where('events.0.href', route('links.event', $upcoming->slug))
            ->where('events.1.name', 'Festival')
            ->where('events.1.photoCount', 3)
            ->where('events.1.date', '2026-11-15')
            ->has('links', 2)
            ->where('links.0.title', 'Inscríbete')
            ->where('links.0.href', route('links.go', $first->id))
            ->where('links.1.title', 'Instagram')
            ->where('links.1.icon', 'instagram')
            ->where('links.1.href', route('links.go', $second->id)));
});

test('with no events to show the page lists only the links', function () {
    PlatformSetting::current()->update(['link_page_event_count' => 0]);
    Event::factory()->published()->create();

    $this->get('/enlaces')
        ->assertInertia(fn (Assert $page) => $page->has('events', 0)->has('links', 0)->where('tagline', null));
});

test('a link click is counted with a copy of its title and goes to its URL', function () {
    $link = LinkPageLink::factory()->create(['title' => 'WhatsApp', 'url' => 'https://wa.me/573001234567']);

    $this->withHeader('User-Agent', BROWSER)
        ->get("/enlaces/ir/{$link->id}")
        ->assertRedirect('https://wa.me/573001234567');

    $hit = LinkPageHit::query()->sole();

    expect($hit->kind)->toBe(LinkPageHitKind::Click)
        ->and($hit->link_page_link_id)->toBe($link->id)
        ->and($hit->label)->toBe('WhatsApp');
});

test('every click counts, also from the same browser', function () {
    $link = LinkPageLink::factory()->create();

    $this->withHeader('User-Agent', BROWSER)->get("/enlaces/ir/{$link->id}");
    $this->withHeader('User-Agent', BROWSER)->withCookie(RecordLinkPageHit::COOKIE, '1')->get("/enlaces/ir/{$link->id}");

    expect(hits(LinkPageHitKind::Click))->toBe(2);
});

test('an inactive or deleted link goes back to the page without counting', function () {
    $inactive = LinkPageLink::factory()->inactive()->create();

    $this->withHeader('User-Agent', BROWSER)->get("/enlaces/ir/{$inactive->id}")->assertRedirect(route('links.show'));
    $this->withHeader('User-Agent', BROWSER)->get('/enlaces/ir/999999')->assertRedirect(route('links.show'));

    expect(hits(LinkPageHitKind::Click))->toBe(0);
});

test('an event click is counted and goes to the event page', function () {
    $event = Event::factory()->published()->create(['name' => 'Festival']);

    $this->withHeader('User-Agent', BROWSER)
        ->get("/enlaces/evento/{$event->slug}")
        ->assertRedirect(route('events.show', $event));

    $hit = LinkPageHit::query()->sole();

    expect($hit->event_id)->toBe($event->id)
        ->and($hit->label)->toBe('Festival');
});

test('a draft or unknown event goes back to the page without counting', function () {
    $draft = Event::factory()->create();

    $this->withHeader('User-Agent', BROWSER)->get("/enlaces/evento/{$draft->slug}")->assertRedirect(route('links.show'));
    $this->withHeader('User-Agent', BROWSER)->get('/enlaces/evento/no-existe')->assertRedirect(route('links.show'));

    expect(LinkPageHit::query()->count())->toBe(0);
});

test('deleting a link keeps its clicks with the copied title', function () {
    $link = LinkPageLink::factory()->create(['title' => 'Viejo']);
    $this->withHeader('User-Agent', BROWSER)->get("/enlaces/ir/{$link->id}");

    $link->delete();

    $hit = LinkPageHit::query()->sole();
    expect($hit->link_page_link_id)->toBeNull()
        ->and($hit->label)->toBe('Viejo');
});
