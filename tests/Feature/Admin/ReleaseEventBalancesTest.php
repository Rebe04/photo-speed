<?php

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Actions\Payouts\MarkPayoutPaid;
use App\Actions\Payouts\PreparePayout;
use App\Actions\Sales\RecordSale;
use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Payments\PaymentUpdate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * «Liquidar ahora» (§3.4): el superadmin deja disponible ya lo pendiente de
 * un evento cuya subida venció, y el retracto posterior lo asume la
 * plataforma.
 */

beforeEach(function () {
    Notification::fake();
    // Martes 17 de noviembre de 2026: el retracto de una orden de hoy sigue abierto.
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'America/Bogota'));
    config(['photospeed.super_admins' => ['boss@example.com']]);

    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->event = Event::factory()->published(['upload_deadline' => now()->subDay()->endOfDay()])->create();

    $photographer = User::factory()->withIdentity()->create()->assignRole([Role::Athlete, Role::Photographer]);
    PhotographerProfile::factory()->for($photographer)->verified()->create();
    PayoutAccount::factory()->for($photographer)->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->for($photographer, 'photographer')->create();
    $this->photographer = $photographer;
});

function releasePhoto(EventPhotographer $enrollment, ?string $bib = null): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()->subDays(2)]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
    }

    return $photo;
}

/**
 * Una orden pagada en la pasarela de prueba y registrada en el libro.
 */
function releaseOrder(Event $event, Photo|string $item): Order
{
    $line = $item instanceof Photo
        ? ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => 12000]
        : ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => 40000];
    $buyer = User::factory()->create();
    $order = Order::factory()->for($event)->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email, 'subtotal' => $line['price']]);
    $order->items()->create($line);
    $payment = Payment::factory()->for($order)->create();

    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate($payment->reference, 'tx-'.$payment->id, PaymentStatus::Approved, $order->subtotal * 100, 'COP', 'NEQUI', []));
    app(RecordSale::class)->handle($order->refresh());

    return $order->refresh();
}

function photographerShare(User $photographer): int
{
    return (int) LedgerEntry::query()->where('beneficiary_id', $photographer->id)->sum('amount');
}

test('only the super admin settles an event now', function () {
    releaseOrder($this->event, releasePhoto($this->enrollment));
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('release', null));

    $this->actingAs($admin)->post(route('admin.sales.events.release', $this->event))->assertForbidden();

    expect(LedgerEntry::query()->where('status', LedgerEntryStatus::Available)->count())->toBe(0);
});

test('the pending parts become available now and the payout can be prepared', function () {
    Log::spy();
    $order = releaseOrder($this->event, releasePhoto($this->enrollment));
    $other = releaseOrder(Event::factory()->published(['upload_deadline' => now()->subDay()->endOfDay()])->create(), Photo::factory()->ready()->create());
    $share = photographerShare($this->photographer);
    // Lo del fotógrafo y lo del organizador; lo de la plataforma no se paga.
    $beneficiaries = LedgerEntry::query()->whereNotNull('beneficiary_id')->whereIn('order_item_id', $order->items()->select('id'));
    $pending = (int) $beneficiaries->sum('amount');
    $count = $beneficiaries->count();

    $this->actingAs($this->super)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('release.uploadClosed', true)
            ->where('release.pending', $pending));

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.sales.events.show', $this->event));

    $entries = LedgerEntry::query()->whereHas('orderItem.order', fn ($order) => $order->whereBelongsTo($this->event))->get();

    expect($entries->every(fn (LedgerEntry $entry) => $entry->status === LedgerEntryStatus::Available && $entry->available_at->lte(now())))->toBeTrue()
        ->and(LedgerEntry::query()->whereIn('order_item_id', $other->items()->select('id'))->pluck('status')->unique()->all())->toBe([LedgerEntryStatus::Pending])
        ->and(app(PreparePayout::class)->handle($this->photographer, $this->super)->amount)->toBe($share);

    Log::shouldHaveReceived('notice')->with('Super admin released the balances of an event early.', [
        'admin_id' => $this->super->id,
        'event_id' => $this->event->id,
        'entries' => $count,
        'amount' => $pending,
    ]);

    // Ya no queda nada pendiente.
    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasErrors(['release' => __('This event has nothing pending to settle.')]);
});

test('an event whose upload is still open cannot be settled now', function () {
    $this->event->rules->forceFill(['upload_deadline' => now()->addDay()->endOfDay()])->save();
    releaseOrder($this->event, releasePhoto($this->enrollment));

    $this->actingAs($this->super)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('release.uploadClosed', false));

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasErrors(['release' => __('The upload of this event is still open. You can settle it when it closes.')]);

    expect(LedgerEntry::query()->pluck('status')->unique()->all())->toBe([LedgerEntryStatus::Pending]);
});

test('the packages not split yet are split before settling', function () {
    // Vendido con la subida abierta; cerró y `sales:settle` todavía no pasó.
    $this->event->rules->forceFill(['upload_deadline' => now()->addDay()->endOfDay()])->save();
    releasePhoto($this->enrollment, '612');
    releasePhoto($this->enrollment, '612');
    $order = releaseOrder($this->event, '612');
    $package = $order->items()->sole();
    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()->endOfDay()])->save();

    expect($package->settled_at)->toBeNull()
        ->and(photographerShare($this->photographer))->toBe(0);

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasNoErrors();

    expect($package->fresh()->settled_at)->not->toBeNull()
        ->and(photographerShare($this->photographer))->toBeGreaterThan(0)
        ->and(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->sole()->status)->toBe(LedgerEntryStatus::Available);
});

test('a withdrawal after the photographer was paid goes through and the platform absorbs it', function () {
    Log::spy();
    $order = releaseOrder($this->event, releasePhoto($this->enrollment));
    $share = photographerShare($this->photographer);

    $this->actingAs($this->super)->post(route('admin.sales.events.release', $this->event));
    $payout = app(PreparePayout::class)->handle($this->photographer, $this->super);

    // Con el borrador abierto todavía no: el admin podría estar transfiriendo.
    $this->actingAs($order->buyer)->post(route('orders.withdraw', $order))->assertSessionHasErrors('withdrawal');

    app(MarkPayoutPaid::class)->handle($payout, 'TR-1', CarbonImmutable::now(), $this->super);

    $this->actingAs($order->buyer)
        ->post(route('orders.withdraw', $order))
        ->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and(LedgerEntry::query()->sole())
        ->beneficiary_id->toBe($this->photographer->id)
        ->amount->toBe($share)
        ->payout_id->toBe($payout->id);

    Log::shouldHaveReceived('notice')->with('An order was withdrawn after its parts were paid out: the platform absorbs them.', [
        'order' => $order->id,
        'amount' => $share,
    ]);
});
