<?php

use App\Enums\EventStatus;
use App\Enums\OrderItemType;
use App\Enums\Role;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\EventRule;
use App\Models\Order;
use App\Models\Photo;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Notifications\EventCancelled;
use App\Support\Media;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Cancelar un evento publicado (§4.1, 1.41): solo el superadmin. Sin fotos,
 * órdenes ni paquetes patrocinados se borra; con ellos queda oculto y sin
 * ventas, y quien compró conserva sus fotos.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    config(['photospeed.super_admins' => ['boss@example.com']]);

    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole([Role::Athlete, Role::Admin]);
    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->published()->create(['name' => 'Carrera Ñapa del Río']);
});

/**
 * @return array<string, string>
 */
function cancelForm(Event $event, array $overrides = []): array
{
    return ['reason' => 'El organizador la canceló por falta de permisos.', 'confirmation' => $event->name, ...$overrides];
}

test('only the super admin sees the events list', function () {
    $admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);

    $this->actingAs($admin)->get(route('admin.events.index'))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('admin.events.index'))->assertForbidden();

    Event::factory()->create(['name' => 'Borrador escondido']);

    $this->actingAs($this->super)
        ->get(route('admin.events.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/events/index')
            ->where('total', 1)
            ->where('events.0.name', 'Carrera Ñapa del Río')
            ->where('events.0.canCancel', true)
            ->where('events.0.willDelete', true));
});

test('the list searches by name without accents or case', function () {
    Event::factory()->published()->create(['name' => 'Media Maratón del Meta']);

    $this->actingAs($this->super)
        ->get(route('admin.events.index', ['q' => 'NAPA DEL RIO']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->where('events.0.name', 'Carrera Ñapa del Río'));
});

test('an event without photos or orders is deleted with its rules, enrollments, coupons and cover', function () {
    Log::spy();
    Media::disk()->put("events/{$this->event->id}/cover/abc-720.webp", 'webp');
    $approved = EventPhotographer::factory()->for($this->event)->create();
    $pending = EventPhotographer::factory()->for($this->event)->pending()->create();
    $rejected = EventPhotographer::factory()->for($this->event)->rejected()->create();
    $coupon = Coupon::factory()->for($this->event)->organizer()->create();

    $this->actingAs($this->super)
        ->from(route('admin.events.index'))
        ->delete(route('admin.events.destroy', $this->event), cancelForm($this->event))
        ->assertRedirect(route('admin.events.index'))
        ->assertSessionHasNoErrors();

    expect(Event::query()->whereKey($this->event->id)->exists())->toBeFalse()
        ->and(EventRule::query()->where('event_id', $this->event->id)->exists())->toBeFalse()
        ->and(EventPhotographer::query()->where('event_id', $this->event->id)->exists())->toBeFalse()
        ->and(Coupon::query()->whereKey($coupon->id)->exists())->toBeFalse();
    Storage::disk(Media::diskName())->assertMissing("events/{$this->event->id}/cover/abc-720.webp");

    Notification::assertSentTo([$approved->photographer, $pending->photographer], EventCancelled::class,
        fn (EventCancelled $notification) => $notification->eventName === 'Carrera Ñapa del Río');
    Notification::assertNotSentTo($rejected->photographer, EventCancelled::class);
    Log::shouldHaveReceived('notice')->withArgs(fn (string $message, array $context) => $message === 'Super admin deleted a published event.'
        && $context['admin_id'] === $this->super->id
        && $context['photographers_notified'] === 2);
});

test('the organizer enrolled as a photographer gets no notice', function () {
    $own = EventPhotographer::factory()->for($this->event)->by($this->organizer)->create();

    $this->actingAs($this->super)->delete(route('admin.events.destroy', $this->event), cancelForm($this->event));

    Notification::assertNotSentTo($own->photographer, EventCancelled::class);
});

test('an event with photos is hidden, stops selling and keeps its data', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->create();
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();

    $this->actingAs($this->super)
        ->delete(route('admin.events.destroy', $this->event), cancelForm($this->event))
        ->assertSessionHasNoErrors();

    $event = $this->event->refresh();
    expect($event->status)->toBe(EventStatus::Cancelled)
        ->and($event->cancelled_by)->toBe($this->super->id)
        ->and($event->cancelled_at)->not->toBeNull()
        ->and($event->cancellation_reason)->toBe('El organizador la canceló por falta de permisos.')
        ->and($photo->fresh())->not->toBeNull()
        ->and($enrollment->fresh())->not->toBeNull();
    Notification::assertSentTo($enrollment->photographer, EventCancelled::class);

    // Sin página pública, búsqueda, carrito ni pago.
    auth()->logout();
    $this->get(route('events.show', $event->slug))->assertNotFound();
    $this->get(route('events.results', ['event' => $event->slug, 'dorsal' => '123']))->assertNotFound();
    $this->post(route('events.cart.store', $event->slug), ['photos' => [$photo->id]])->assertNotFound();
    $this->get(route('events.checkout.show', $event->slug))->assertNotFound();

    // El fotógrafo ya no lo ve ni sube fotos.
    $this->actingAs($enrollment->photographer)->get(route('photographer.events.show', $event->slug))->assertNotFound();
});

test('an event with orders is hidden: buyers keep their purchase and pending orders can no longer be paid', function () {
    $enrollment = EventPhotographer::factory()->for($this->event)->create();
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $paid = Order::factory()->for($this->event)->paid()->create();
    $paid->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 12000]);
    $pending = Order::factory()->for($this->event)->create();
    $pending->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 12000]);

    $this->actingAs($this->super)
        ->delete(route('admin.events.destroy', $this->event), cancelForm($this->event))
        ->assertSessionHasNoErrors();

    expect($this->event->refresh()->status)->toBe(EventStatus::Cancelled)
        ->and($paid->fresh())->not->toBeNull()
        ->and($pending->refresh()->canBePaid())->toBeFalse();

    $this->actingAs($paid->buyer)
        ->get(route('orders.show', $paid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('order.eventCancelled', true));

    $this->actingAs($pending->buyer)
        ->post(route('orders.pay', $pending))
        ->assertSessionHasErrors('payment');
});

test('an event with sponsor packages is hidden, not deleted', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->published()->create(['sponsored' => true]);
    SponsorPackage::factory()->for($event)->create();

    $this->actingAs($this->super)
        ->delete(route('admin.events.destroy', $event), cancelForm($event))
        ->assertSessionHasNoErrors();

    expect($event->refresh()->status)->toBe(EventStatus::Cancelled);
});

test('the organizer sees a cancelled event read-only: only its sales', function () {
    Photo::factory()->uploadedBy(EventPhotographer::factory()->for($this->event)->create())->ready()->create();
    $this->actingAs($this->super)->delete(route('admin.events.destroy', $this->event), cancelForm($this->event));

    $this->actingAs($this->organizer)->get(route('organizer.events.edit', $this->event))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('organizer.events.rules.edit', $this->event))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('organizer.events.photographers.index', $this->event))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('organizer.events.coupons.index', $this->event))->assertForbidden();
    $this->actingAs($this->organizer)->get(route('organizer.events.bibs.index', $this->event))->assertNotFound();
    $this->actingAs($this->organizer)->get(route('organizer.events.sales.index', $this->event))->assertOk();
});

test('the cancelled event stays in the list, with its reason, and cannot be cancelled again', function () {
    Photo::factory()->uploadedBy(EventPhotographer::factory()->for($this->event)->create())->ready()->create();
    $this->actingAs($this->super)->delete(route('admin.events.destroy', $this->event), cancelForm($this->event));

    $this->actingAs($this->super)
        ->get(route('admin.events.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('events.0.status', 'cancelled')
            ->where('events.0.canCancel', false)
            ->where('events.0.cancellationReason', 'El organizador la canceló por falta de permisos.'));

    $this->actingAs($this->super)
        ->delete(route('admin.events.destroy', $this->event), cancelForm($this->event))
        ->assertForbidden();
});

test('only the super admin cancels, and never a draft', function () {
    $admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);

    $this->actingAs($admin)->delete(route('admin.events.destroy', $this->event), cancelForm($this->event))->assertForbidden();
    $this->actingAs($this->organizer)->delete(route('admin.events.destroy', $this->event), cancelForm($this->event))->assertForbidden();

    $draft = Event::factory()->create();
    $this->actingAs($this->super)->delete(route('admin.events.destroy', $draft), cancelForm($draft))->assertForbidden();

    expect($this->event->refresh()->status)->toBe(EventStatus::Published)
        ->and($draft->fresh())->not->toBeNull();
    Notification::assertNothingSent();
});

test('it needs a reason and the name of the event, in any case', function () {
    $this->actingAs($this->super)
        ->delete(route('admin.events.destroy', $this->event), cancelForm($this->event, ['reason' => '', 'confirmation' => 'Otra carrera']))
        ->assertSessionHasErrors(['reason', 'confirmation']);

    expect($this->event->fresh())->not->toBeNull();

    $this->actingAs($this->super)
        ->delete(route('admin.events.destroy', $this->event), cancelForm($this->event, ['confirmation' => '  carrera ñapa del río ']))
        ->assertSessionHasNoErrors();

    expect($this->event->fresh())->toBeNull();
});
