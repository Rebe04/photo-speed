<?php

use App\Enums\LinkIcon;
use App\Enums\LinkPageHitKind;
use App\Enums\Role;
use App\Models\Event;
use App\Models\LinkPageHit;
use App\Models\LinkPageLink;
use App\Models\PlatformSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin → Enlaces (docs/ESPECIFICACION.md §8, tarea 1.31), solo el superadmin.
 */

beforeEach(function () {
    config(['photospeed.super_admins' => ['boss@example.com']]);

    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->admin = User::factory()->create()->assignRole(Role::Admin);
});

function hit(LinkPageHitKind $kind, string $at, array $attributes = []): LinkPageHit
{
    $hit = new LinkPageHit(['kind' => $kind, ...$attributes]);
    $hit->created_at = CarbonImmutable::parse($at);
    $hit->save();

    return $hit;
}

test('only the superadmin manages the link page', function () {
    $link = LinkPageLink::factory()->create();

    $this->actingAs($this->admin)->get('/admin/links')->assertForbidden();
    $this->actingAs($this->admin)->post('/admin/links', [])->assertForbidden();
    $this->actingAs($this->admin)->put("/admin/links/{$link->id}", [])->assertForbidden();
    $this->actingAs($this->admin)->post("/admin/links/{$link->id}/move", ['direction' => 'up'])->assertForbidden();
    $this->actingAs($this->admin)->delete("/admin/links/{$link->id}")->assertForbidden();
    $this->actingAs($this->admin)->put('/admin/links/settings', ['event_count' => 1])->assertForbidden();

    $this->actingAs($this->super)->get('/admin/links')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/links')
            ->where('settings.eventCount', 2)
            ->has('links', 1)
            ->has('icons', count(LinkIcon::cases()))
            ->where('qrUrl', route('links.qr')));
});

test('the superadmin adds links at the end of the list', function () {
    LinkPageLink::factory()->create(['position' => 0]);

    $this->actingAs($this->super)
        ->post('/admin/links', ['title' => '  Mi   Instagram ', 'url' => 'https://instagram.com/photospeed', 'icon' => 'instagram', 'is_active' => true])
        ->assertRedirect(route('admin.links.index'));

    $link = LinkPageLink::query()->latest('id')->first();

    expect($link->title)->toBe('Mi Instagram')
        ->and($link->icon)->toBe(LinkIcon::Instagram)
        ->and($link->position)->toBe(1)
        ->and($link->is_active)->toBeTrue();
});

test('a link needs a title, an https URL and a known icon', function (array $data, string $error) {
    $this->actingAs($this->super)
        ->post('/admin/links', [...['title' => 'Enlace', 'url' => 'https://photospeed.com.co', 'icon' => 'link', 'is_active' => true], ...$data])
        ->assertSessionHasErrors($error);

    expect(LinkPageLink::query()->count())->toBe(0);
})->with([
    'no title' => [['title' => '   '], 'title'],
    'http' => [['url' => 'http://photospeed.com.co'], 'url'],
    'javascript' => [['url' => 'javascript:alert(1)'], 'url'],
    'not a URL' => [['url' => 'photospeed'], 'url'],
    'unknown icon' => [['icon' => 'snapchat'], 'icon'],
]);

test('the superadmin edits, disables and deletes a link', function () {
    $link = LinkPageLink::factory()->create(['title' => 'Viejo']);

    $this->actingAs($this->super)
        ->put("/admin/links/{$link->id}", ['title' => 'Nuevo', 'url' => 'https://wa.me/573001234567', 'icon' => 'whatsapp', 'is_active' => false])
        ->assertRedirect(route('admin.links.index'));

    expect($link->fresh())
        ->title->toBe('Nuevo')
        ->icon->toBe(LinkIcon::Whatsapp)
        ->is_active->toBeFalse();

    $this->actingAs($this->super)->delete("/admin/links/{$link->id}")->assertRedirect(route('admin.links.index'));

    expect(LinkPageLink::query()->count())->toBe(0);
});

test('the superadmin reorders links with up and down', function () {
    $a = LinkPageLink::factory()->create(['position' => 0]);
    $b = LinkPageLink::factory()->create(['position' => 1]);
    $c = LinkPageLink::factory()->create(['position' => 2]);

    $this->actingAs($this->super)->post("/admin/links/{$c->id}/move", ['direction' => 'up'])->assertRedirect();
    $this->actingAs($this->super)->post("/admin/links/{$a->id}/move", ['direction' => 'up'])->assertRedirect();

    expect(LinkPageLink::query()->ordered()->pluck('id')->all())->toBe([$a->id, $c->id, $b->id]);

    $this->actingAs($this->super)->post("/admin/links/{$a->id}/move", ['direction' => 'down']);

    expect(LinkPageLink::query()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);
});

test('the superadmin sets how many events to show and the short text', function () {
    $this->actingAs($this->super)
        ->put('/admin/links/settings', ['event_count' => 3, 'tagline' => '  Encuentra tus fotos  '])
        ->assertRedirect(route('admin.links.index'));

    expect(PlatformSetting::current())
        ->link_page_event_count->toBe(3)
        ->link_page_tagline->toBe('Encuentra tus fotos');

    $this->actingAs($this->super)->put('/admin/links/settings', ['event_count' => 4])->assertSessionHasErrors('event_count');
    $this->actingAs($this->super)->put('/admin/links/settings', ['event_count' => 0, 'tagline' => ''])->assertRedirect();

    expect(PlatformSetting::current()->link_page_tagline)->toBeNull();
});

test('stats count each kind per Colombian day, both dates included', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00'));

    $link = LinkPageLink::factory()->create(['title' => 'Instagram']);
    $event = Event::factory()->published()->create(['name' => 'Festival']);

    hit(LinkPageHitKind::Scan, '2026-11-14 23:59:59');
    hit(LinkPageHitKind::Scan, '2026-11-15 00:00:00');
    hit(LinkPageHitKind::Scan, '2026-11-15 18:30:00');
    hit(LinkPageHitKind::Visit, '2026-11-16 09:00:00');
    hit(LinkPageHitKind::Scan, '2026-11-17 00:00:00');
    hit(LinkPageHitKind::Click, '2026-11-15 18:31:00', ['event_id' => $event->id, 'label' => 'Festival']);
    hit(LinkPageHitKind::Click, '2026-11-15 18:32:00', ['event_id' => $event->id, 'label' => 'Festival']);
    hit(LinkPageHitKind::Click, '2026-11-16 10:00:00', ['link_page_link_id' => $link->id, 'label' => 'Instagram']);
    hit(LinkPageHitKind::Click, '2026-11-16 10:05:00', ['label' => 'Borrado']);

    $this->actingAs($this->super)
        ->get('/admin/links?from=2026-11-15&to=2026-11-16')
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.from', '2026-11-15')
            ->where('stats.to', '2026-11-16')
            ->where('stats.totals', ['scans' => 2, 'visits' => 1, 'clicks' => 4])
            ->where('stats.daily', [
                ['date' => '2026-11-15', 'scans' => 2, 'visits' => 0],
                ['date' => '2026-11-16', 'scans' => 0, 'visits' => 1],
            ])
            ->has('stats.clicks', 3)
            ->where('stats.clicks.0', ['label' => 'Festival', 'type' => 'event', 'clicks' => 2])
            ->where('stats.clicks.1.clicks', 1)
            ->where('stats.clicks.2.clicks', 1));
});

test('without valid dates the stats cover the last 7 days', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00'));

    $this->actingAs($this->super)
        ->get('/admin/links?from=ayer&to=2026-02-31')
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.from', '2026-11-14')
            ->where('stats.to', '2026-11-20')
            ->has('stats.daily', 7));
});

test('a reversed or too long range is fixed', function () {
    $this->actingAs($this->super)
        ->get('/admin/links?from=2026-11-20&to=2026-11-10')
        ->assertInertia(fn (Assert $page) => $page->where('stats.from', '2026-11-10')->where('stats.to', '2026-11-20'));

    $this->actingAs($this->super)
        ->get('/admin/links?from=2020-01-01&to=2026-11-20')
        ->assertInertia(fn (Assert $page) => $page->has('stats.daily', 366)->where('stats.to', '2026-11-20'));
});
