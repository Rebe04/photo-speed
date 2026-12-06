<?php

use App\Actions\Events\UpdateEventRules;
use App\Actions\Payments\ApplyPaymentUpdate;
use App\Actions\Payouts\RunSettlement;
use App\Actions\Sales\RecordSale;
use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PayoutStatus;
use App\Enums\Role;
use App\Enums\SettlementKind;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrganizerProfile;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\PlatformSetting;
use App\Models\SettlementRun;
use App\Models\User;
use App\Notifications\PayoutCancelled;
use App\Notifications\PayoutSettled;
use App\Payments\PaymentUpdate;
use App\Support\Money;
use App\Support\SettlementSchedule;
use App\Support\SettlementStatement;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Cortes de liquidación (§3.4, tarea 1.42): «Liquidar ahora» de un evento
 * liquida solo ese evento, el general y el automático liquidan todos los
 * eventos cuya subida cerró, y el retracto posterior lo asume la plataforma.
 */

beforeEach(function () {
    Notification::fake();
    // Martes 17 de noviembre de 2026: el retracto de una orden de hoy sigue abierto.
    $this->travelTo(CarbonImmutable::parse('2026-11-17 10:00', 'America/Bogota'));
    config(['photospeed.super_admins' => ['boss@example.com']]);
    PlatformSetting::current()->update(['transfer_fee_bps' => 0]);

    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->event = Event::factory()->published(['upload_deadline' => now()->subDay()->endOfDay()])->create();

    $photographer = User::factory()->withIdentity()->create()->assignRole([Role::Athlete, Role::Photographer]);
    PhotographerProfile::factory()->for($photographer)->verified()->create();
    PayoutAccount::factory()->for($photographer)->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->for($photographer, 'photographer')->create();
    $this->photographer = $photographer;
});

function settlementPhoto(EventPhotographer $enrollment, ?string $bib = null): Photo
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
function settlementOrder(Event $event, Photo|string $item): Order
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

/**
 * Lo que el libro le debe a la persona, en un evento o en todos.
 */
function settlementShare(User $beneficiary, ?Event $event = null): int
{
    return (int) LedgerEntry::query()
        ->where('beneficiary_id', $beneficiary->id)
        ->when($event !== null, fn ($query) => $query->whereHas('orderItem.order', fn ($order) => $order->whereBelongsTo($event)))
        ->sum('amount');
}

/**
 * Las partes de un evento.
 *
 * @return Collection<int, LedgerEntry>
 */
function settlementEntries(Event $event)
{
    return LedgerEntry::query()->whereHas('orderItem.order', fn ($order) => $order->whereBelongsTo($event))->get();
}

test('only the super admin settles now, an event or all of them', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('release', null));

    $this->actingAs($admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canSettle', false));

    $this->actingAs($admin)->post(route('admin.sales.events.release', $this->event))->assertForbidden();
    $this->actingAs($admin)->post(route('admin.payouts.settle'))->assertForbidden();

    $this->actingAs($this->super)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canSettle', true));

    expect(SettlementRun::query()->count())->toBe(0)
        ->and(Payout::query()->count())->toBe(0);
});

test('settling an event now settles only that event, even if the photographer is owed money in another one', function () {
    Log::spy();
    $other = Event::factory()->published(['upload_deadline' => now()->subDays(3)->endOfDay()])->create();
    $otherEnrollment = EventPhotographer::factory()->for($other)->for($this->photographer, 'photographer')->create();
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($other, settlementPhoto($otherEnrollment));
    $share = settlementShare($this->photographer, $this->event);
    // Lo del fotógrafo y lo del organizador; lo de la plataforma no se paga.
    $pending = (int) settlementEntries($this->event)->whereNotNull('beneficiary_id')->sum('amount');

    expect($share)->toBeGreaterThan(0)
        ->and(settlementShare($this->photographer, $other))->toBeGreaterThan(0);

    $this->actingAs($this->super)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('release.uploadClosed', true)
            ->where('release.pending', $pending));

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.sales.events.show', $this->event))
        // El organizador del evento no está aprobado ni tiene cuenta de pago: espera.
        ->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Liquidamos 1 liquidación por '.Money::format($share).'. Transfiérela desde Finanzas. 1 persona espera: sin verificar o sin cuenta de pago.',
        ]);

    $run = SettlementRun::query()->sole();
    $payout = Payout::query()->sole();

    expect($run)
        ->kind->toBe(SettlementKind::Event)
        ->event_id->toBe($this->event->id)
        ->created_by->toBe($this->super->id)
        ->payouts_count->toBe(1)
        ->amount->toBe($share)
        ->skipped_count->toBe(1)
        ->and($payout)
        ->beneficiary_id->toBe($this->photographer->id)
        ->settlement_run_id->toBe($run->id)
        ->status->toBe(PayoutStatus::Draft)
        ->amount->toBe($share)
        ->and($payout->lines()->sole())
        ->event_id->toBe($this->event->id)
        ->beneficiary_type->toBe(BeneficiaryType::Photographer)
        ->photos->toBe(2)
        ->packages->toBe(0)
        ->amount->toBe($share);

    // Lo del otro evento sigue sin liquidar.
    expect(settlementEntries($other)->pluck('payout_id')->unique()->all())->toBe([null])
        ->and(settlementEntries($this->event)->where('beneficiary_id', $this->photographer->id)->pluck('payout_id')->unique()->all())->toBe([$payout->id]);

    Log::shouldHaveReceived('notice')->with('A settlement run was made.', [
        'run_id' => $run->id,
        'kind' => 'event',
        'admin_id' => $this->super->id,
        'event_id' => $this->event->id,
        'payouts' => 1,
        'amount' => $share,
        'skipped' => 1,
    ]);

    // Solo queda lo del organizador, que no se puede liquidar todavía.
    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasErrors(['settlement' => __('Nobody can be settled yet: they still have to be verified or register their payout account.')]);

    expect(SettlementRun::query()->count())->toBe(1);
});

test('an event with nothing pending cannot be settled now', function () {
    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasErrors(['settlement' => __('This event has nothing pending to settle.')]);

    expect(SettlementRun::query()->count())->toBe(0);
});

test('an event whose upload is still open cannot be settled now, and its sales enter the first cut after it closes', function () {
    $closes = now()->addDay()->endOfDay()->startOfSecond();
    $this->event->rules->forceFill(['upload_deadline' => $closes])->save();
    settlementOrder($this->event, settlementPhoto($this->enrollment));

    expect(settlementEntries($this->event)->every(fn (LedgerEntry $entry) => $entry->available_at->equalTo($closes)))->toBeTrue();

    $this->actingAs($this->super)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page->where('release.uploadClosed', false));

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasErrors(['settlement' => __('The upload of this event is still open. You can settle it when it closes.')]);

    // Ni el corte general la toca: con la subida abierta no entran ni las fotos sueltas.
    $this->actingAs($this->super)
        ->post(route('admin.payouts.settle'))
        ->assertSessionHasErrors(['settlement' => __('Nobody has a balance to settle in the events whose upload closed.')]);

    expect(Payout::query()->count())->toBe(0)
        ->and(LedgerEntry::query()->pluck('status')->unique()->all())->toBe([LedgerEntryStatus::Pending]);
});

test('a sale enters a cut from its payment when the upload already closed', function () {
    $order = settlementOrder($this->event, settlementPhoto($this->enrollment));

    expect(settlementEntries($this->event)->every(fn (LedgerEntry $entry) => $entry->available_at->equalTo($order->paid_at)))->toBeTrue();
});

test('changing the upload deadline moves when what was sold enters a cut', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    $closes = CarbonImmutable::parse('2026-11-20 18:00');

    app(UpdateEventRules::class)->handle($this->event, ['upload_deadline' => $closes]);

    expect(settlementEntries($this->event)->every(fn (LedgerEntry $entry) => $entry->available_at->equalTo($closes)))->toBeTrue();

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasErrors('settlement');
});

test('the packages not split yet are split before settling an event', function () {
    // Vendido con la subida abierta; cerró y `sales:settle` todavía no pasó.
    $this->event->rules->forceFill(['upload_deadline' => now()->addDay()->endOfDay()])->save();
    settlementPhoto($this->enrollment, '612');
    settlementPhoto($this->enrollment, '612');
    $order = settlementOrder($this->event, '612');
    $package = $order->items()->sole();
    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()->endOfDay()])->save();

    expect($package->settled_at)->toBeNull()
        ->and(settlementShare($this->photographer))->toBe(0);

    $this->actingAs($this->super)
        ->post(route('admin.sales.events.release', $this->event))
        ->assertSessionHasNoErrors();

    $share = settlementShare($this->photographer);

    expect($package->fresh()->settled_at)->not->toBeNull()
        ->and($share)->toBeGreaterThan(0)
        ->and(Payout::query()->sole())
        ->amount->toBe($share)
        ->and(Payout::query()->sole()->lines()->sole())
        ->photos->toBe(0)
        ->packages->toBe(1);
});

test('settling all now settles every event whose upload closed, and leaves the open ones', function () {
    $other = Event::factory()->published(['upload_deadline' => now()->subDays(3)->endOfDay()])->create();
    $open = Event::factory()->published(['upload_deadline' => now()->addDays(2)->endOfDay()])->create();
    $otherEnrollment = EventPhotographer::factory()->for($other)->for($this->photographer, 'photographer')->create();
    $openEnrollment = EventPhotographer::factory()->for($open)->for($this->photographer, 'photographer')->create();
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($other, settlementPhoto($otherEnrollment));
    settlementOrder($open, settlementPhoto($openEnrollment));
    $share = settlementShare($this->photographer, $this->event) + settlementShare($this->photographer, $other);

    $this->actingAs($this->super)
        ->post(route('admin.payouts.settle'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.finances.index'))
        // Los organizadores de los dos eventos cerrados esperan.
        ->assertInertiaFlash('toast', [
            'type' => 'success',
            'message' => 'Liquidamos 1 liquidación por '.Money::format($share).'. Transfiérela desde Finanzas. 2 personas esperan: sin verificar o sin cuenta de pago.',
        ]);

    $run = SettlementRun::query()->sole();
    $payout = Payout::query()->sole();

    expect($run)
        ->kind->toBe(SettlementKind::All)
        ->event_id->toBeNull()
        ->created_by->toBe($this->super->id)
        ->amount->toBe($share)
        ->skipped_count->toBe(2)
        ->and($payout->amount)->toBe($share)
        ->and($payout->lines()->orderBy('event_id')->pluck('event_id')->all())->toBe([$this->event->id, $other->id])
        ->and(settlementEntries($open)->pluck('payout_id')->unique()->all())->toBe([null]);
});

test('a withdrawal after the cut goes through and the platform absorbs the settled parts', function () {
    Log::spy();
    $order = settlementOrder($this->event, settlementPhoto($this->enrollment));
    $share = settlementShare($this->photographer);
    $organizer = (int) settlementEntries($this->event)->where('beneficiary_type', BeneficiaryType::Organizer)->sum('amount');

    $this->actingAs($this->super)->post(route('admin.sales.events.release', $this->event))->assertSessionHasNoErrors();
    $payout = Payout::query()->sole();

    // Con la liquidación por transferir: el corte no espera el retracto.
    $this->actingAs($order->buyer)
        ->post(route('orders.withdraw', $order))
        ->assertSessionHasNoErrors();

    // Queda la parte liquidada del fotógrafo; la del organizador, sin liquidar, se borra.
    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and($organizer)->toBeGreaterThan(0)
        ->and(LedgerEntry::query()->sole())
        ->beneficiary_id->toBe($this->photographer->id)
        ->amount->toBe($share)
        ->payout_id->toBe($payout->id)
        ->and($payout->fresh()->amount)->toBe($share);

    Log::shouldHaveReceived('notice')->with('An order was withdrawn after its parts were settled: the platform absorbs them.', [
        'order' => $order->id,
        'amount' => $share,
    ]);
});

test('the automatic cut runs on the 15th and on the last day of the month at 8 a.m., on one server', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command ?? '', 'payouts:settle'))
        ->values();

    expect($events)->toHaveCount(2)
        ->and($events->every(fn ($event) => $event->withoutOverlapping && $event->onOneServer))->toBeTrue()
        ->and($events[0]->expression)->toBe('0 8 15 * *')
        // El día lo calcula Laravel al cargar el programa, cada minuto: el último del mes en curso.
        ->and($events[1]->expression)->toMatch('/^0 8 (28|29|30|31) \* \*$/');
});

test('the automatic cut settles once a day, even with nothing to settle', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    $share = settlementShare($this->photographer);

    $this->artisan('payouts:settle')->assertSuccessful();
    $this->artisan('payouts:settle')->expectsOutputToContain('El corte automático de hoy ya se hizo.')->assertSuccessful();

    expect(SettlementRun::query()->sole())
        ->kind->toBe(SettlementKind::Scheduled)
        ->created_by->toBeNull()
        ->payouts_count->toBe(1)
        ->amount->toBe($share)
        ->and(Payout::query()->sole())
        ->created_by->toBeNull()
        ->amount->toBe($share);

    // Al día siguiente no hay nada que liquidar: el corte queda registrado en cero.
    $this->travel(1)->day();
    $this->artisan('payouts:settle')->assertSuccessful();

    expect(SettlementRun::query()->latest('id')->first())
        ->payouts_count->toBe(0)
        ->amount->toBe(0)
        ->and(Payout::query()->count())->toBe(1);
});

test('the next automatic cut is the 15th or the last day of the month at 8 a.m.', function (string $from, string $next) {
    expect(SettlementSchedule::next(CarbonImmutable::parse($from))->format('Y-m-d H:i'))->toBe($next);
})->with([
    'mid month' => ['2026-11-17 10:00', '2026-11-30 08:00'],
    'early on the 15th' => ['2026-11-15 07:59', '2026-11-15 08:00'],
    'at the cut' => ['2026-11-15 08:00', '2026-11-30 08:00'],
    'after the last day' => ['2026-11-30 09:00', '2026-12-15 08:00'],
    'end of the year' => ['2026-12-31 08:30', '2027-01-15 08:00'],
    'february' => ['2027-02-16 00:00', '2027-02-28 08:00'],
    'leap february' => ['2028-02-20 12:00', '2028-02-29 08:00'],
]);

/*
 * Pantallas de los cortes (§3.4, tarea 1.43): la vista previa de «Liquidar
 * ahora», el historial de cortes y el próximo corte en los paneles.
 */

test('the preview of settling now shows who is settled with each event and who waits and why, as the cut then does', function () {
    PlatformSetting::current()->update(['transfer_fee_bps' => 200]);
    $other = Event::factory()->published(['upload_deadline' => now()->subDays(3)->endOfDay()])->create(['organizer_id' => $this->event->organizer_id]);
    $otherEnrollment = EventPhotographer::factory()->for($other)->for($this->photographer, 'photographer')->create();
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($other, settlementPhoto($otherEnrollment));
    // Con la subida abierta no entra a la vista previa ni al corte.
    $open = Event::factory()->published(['upload_deadline' => now()->addDays(2)])->create();
    $openEnrollment = EventPhotographer::factory()->for($open)->for($this->photographer, 'photographer')->create();
    settlementOrder($open, settlementPhoto($openEnrollment));

    $share = settlementShare($this->photographer, $this->event) + settlementShare($this->photographer, $other);
    $fee = PlatformSetting::current()->transferFee($share);
    $organizer = $this->event->organizer;

    expect($fee)->toBeGreaterThan(0);

    $this->actingAs($this->super)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page
            // Solo al abrir el diálogo.
            ->missing('settlementPreview')
            ->reloadOnly('settlementPreview', fn (Assert $reload) => $reload
                ->where('settlementPreview.payouts', 1)
                ->where('settlementPreview.amount', $share)
                ->where('settlementPreview.transferAmount', $share - $fee)
                ->where('settlementPreview.waiting', 1)
                ->where('settlementPreview.packagesPending', 0)
                ->has('settlementPreview.people', 2)
                ->where('settlementPreview.people.0', [
                    'id' => $this->photographer->id,
                    'name' => $this->photographer->name,
                    'roles' => ['photographer'],
                    'events' => [
                        ['id' => $this->event->id, 'name' => $this->event->name, 'amount' => settlementShare($this->photographer, $this->event)],
                        ['id' => $other->id, 'name' => $other->name, 'amount' => settlementShare($this->photographer, $other)],
                    ],
                    'amount' => $share,
                    'transferFee' => $fee,
                    'transferAmount' => $share - $fee,
                    'waits' => [],
                ])
                // El organizador no está aprobado ni tiene cuenta de pago.
                ->where('settlementPreview.people.1.id', $organizer->id)
                ->where('settlementPreview.people.1.roles', ['organizer'])
                ->where('settlementPreview.people.1.amount', settlementShare($organizer))
                ->where('settlementPreview.people.1.transferFee', 0)
                ->where('settlementPreview.people.1.waits', ['organizer', 'account'])));

    // La vista previa no escribe nada.
    expect(SettlementRun::query()->count())->toBe(0)
        ->and(LedgerEntry::query()->whereNotNull('payout_id')->count())->toBe(0);

    $this->actingAs($this->super)->post(route('admin.payouts.settle'))->assertSessionHasNoErrors();

    expect(Payout::query()->sole())
        ->beneficiary_id->toBe($this->photographer->id)
        ->amount->toBe($share)
        ->transfer_fee->toBe($fee)
        ->and(SettlementRun::query()->sole()->skipped_count)->toBe(1);
});

test('only the super admin gets the preview of settling now', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('settlementPreview')
            ->reload(fn (Assert $reload) => $reload->missing('settlementPreview'), only: ['settlementPreview']));

    $this->actingAs($admin)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->reload(fn (Assert $reload) => $reload->missing('settlementPreview'), only: ['settlementPreview']));
});

test('the preview of settling an event shows only that event and the packages it splits first', function () {
    $other = Event::factory()->published(['upload_deadline' => now()->subDays(3)->endOfDay()])->create();
    $otherEnrollment = EventPhotographer::factory()->for($other)->for($this->photographer, 'photographer')->create();
    // El paquete se vendió con la subida abierta; cerró y `sales:settle` todavía no pasó.
    $this->event->rules->forceFill(['upload_deadline' => now()->addDay()->endOfDay()])->save();
    settlementPhoto($this->enrollment, '512');
    settlementOrder($this->event, '512');
    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()->endOfDay()])->save();
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($other, settlementPhoto($otherEnrollment));
    // Antes de repartir el paquete, el fotógrafo solo tiene lo de la foto suelta.
    $photoShare = settlementShare($this->photographer, $this->event);

    $this->actingAs($this->super)
        ->get(route('admin.sales.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('settlementPreview')
            ->reloadOnly('settlementPreview', fn (Assert $reload) => $reload
                ->where('settlementPreview.packagesPending', 1)
                ->where('settlementPreview.payouts', 1)
                ->where('settlementPreview.amount', $photoShare)
                // El fotógrafo y el organizador de este evento, no el del otro.
                ->has('settlementPreview.people', 2)
                ->where('settlementPreview.people.0.id', $this->photographer->id)
                ->where('settlementPreview.people.0.events', [
                    ['id' => $this->event->id, 'name' => $this->event->name, 'amount' => $photoShare],
                ])
                ->where('settlementPreview.people.1.id', $this->event->organizer_id)));
});

test('the history of cuts shows each one by person and by event, and the cancelled payouts', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    $share = settlementShare($this->photographer);

    $this->actingAs($this->super)->post(route('admin.sales.events.release', $this->event))->assertSessionHasNoErrors();
    $this->travel(1)->hours();
    // El automático no tiene a quién liquidar: el organizador sigue esperando.
    $this->artisan('payouts:settle')->assertSuccessful();

    $byEvent = SettlementRun::query()->where('kind', SettlementKind::Event)->sole();
    $scheduled = SettlementRun::query()->where('kind', SettlementKind::Scheduled)->sole();
    $payout = Payout::query()->sole();
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)
        ->get(route('admin.finances.settlements.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/finances/settlements')
            ->where('runs', [
                [
                    'id' => $scheduled->id,
                    'kind' => 'scheduled',
                    'event' => null,
                    'cutoffAt' => $scheduled->cutoff_at->toIso8601String(),
                    'createdBy' => null,
                    'payouts' => 0,
                    'amount' => 0,
                    'waiting' => 1,
                    'cancelled' => 0,
                ],
                [
                    'id' => $byEvent->id,
                    'kind' => 'event',
                    'event' => ['id' => $this->event->id, 'name' => $this->event->name],
                    'cutoffAt' => $byEvent->cutoff_at->toIso8601String(),
                    'createdBy' => $this->super->name,
                    'payouts' => 1,
                    'amount' => $share,
                    'waiting' => 1,
                    'cancelled' => 0,
                ],
            ]));

    $this->actingAs($admin)
        ->get(route('admin.finances.settlements.show', $byEvent))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/finances/settlement')
            ->where('run.id', $byEvent->id)
            ->where('people', [[
                'id' => $payout->id,
                'beneficiary' => ['id' => $this->photographer->id, 'name' => $this->photographer->name],
                'roles' => ['photographer'],
                'amount' => $share,
                'transferFee' => 0,
                'transferAmount' => $share,
                'status' => 'draft',
                'paidAt' => null,
            ]])
            ->where('events', [[
                'id' => $this->event->id,
                'name' => $this->event->name,
                'photos' => 2,
                'packages' => 0,
                'photographers' => $share,
                'organizer' => 0,
                'amount' => $share,
            ]]));

    // El libro de la persona lleva al corte de su liquidación.
    $this->actingAs($admin)
        ->get(route('admin.finances.beneficiaries.show', $this->photographer))
        ->assertInertia(fn (Assert $page) => $page->where('drafts.0.settlementRunId', $byEvent->id));

    // Al cancelarla se borra con su resumen; el corte guarda lo que se creó.
    $this->actingAs($this->super)->delete(route('admin.payouts.destroy', $payout))->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->get(route('admin.finances.settlements.show', $byEvent))
        ->assertInertia(fn (Assert $page) => $page
            ->where('run.payouts', 1)
            ->where('run.amount', $share)
            ->where('run.cancelled', 1)
            ->where('people', [])
            ->where('events', []));
});

test('only admins see the history of cuts', function () {
    $run = app(RunSettlement::class)->handle(SettlementKind::Scheduled);

    $this->actingAs($this->photographer)->get(route('admin.finances.settlements.index'))->assertForbidden();
    $this->actingAs($this->photographer)->get(route('admin.finances.settlements.show', $run))->assertForbidden();
});

test('the photographer and the organizer see the next cut', function () {
    $next = SettlementSchedule::next()->toIso8601String();

    // Martes 17 de noviembre: el próximo es el último día del mes.
    expect($next)->toBe(CarbonImmutable::parse('2026-11-30 08:00', 'America/Bogota')->toIso8601String());

    $this->actingAs($this->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('photographer/dashboard')
            ->where('nextCut', $next));

    $this->actingAs($this->event->organizer)
        ->get(route('organizer.events.sales.index', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/sales')
            ->where('nextCut', $next));
});

test('the photographer and the organizer see apart what is already settled, and by when it arrives', function () {
    OrganizerProfile::factory()->for($this->event->organizer)->approved()->create();
    PayoutAccount::factory()->for($this->event->organizer)->create();
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    $photographer = settlementShare($this->photographer, $this->event);
    $organizer = settlementShare($this->event->organizer, $this->event);

    $this->actingAs($this->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('balances', ['pending' => 0, 'available' => $photographer, 'settling' => 0, 'paid' => 0])
            ->where('settlingBy', null));

    $this->actingAs($this->super)->post(route('admin.payouts.settle'))->assertSessionHasNoErrors();

    // Martes 17 de noviembre más 5 días hábiles: martes 24.
    $this->actingAs($this->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('balances', ['pending' => 0, 'available' => 0, 'settling' => $photographer, 'paid' => 0])
            ->where('settlingBy', '2026-11-24'));

    $this->actingAs($this->event->organizer)
        ->get(route('organizer.events.sales.index', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('commission', ['pending' => 0, 'available' => 0, 'settling' => $organizer, 'paid' => 0, 'total' => $organizer])
            ->where('settlingBy', '2026-11-24'));
});

/*
 * El correo de cada corte con el PDF del resumen (§3.4, tarea 1.44).
 */

test('each person settled in a cut gets an email with the summary in PDF, and who waits gets nothing', function () {
    PlatformSetting::current()->update(['transfer_fee_bps' => 200]);
    settlementOrder($this->event, settlementPhoto($this->enrollment));

    app(RunSettlement::class)->handle(SettlementKind::Scheduled);

    $payout = Payout::query()->whereBelongsTo($this->photographer, 'beneficiary')->sole();
    $last4 = substr($this->photographer->payoutAccount->details['phone'], -4);
    $receives = Money::format($payout->transferAmount());

    expect($payout->transfer_fee)->toBeGreaterThan(0);

    Notification::assertSentToTimes($this->photographer, PayoutSettled::class, 1);
    Notification::assertSentTo($this->photographer, PayoutSettled::class, function (PayoutSettled $notification) use ($payout, $last4, $receives) {
        $mail = $notification->toMail($this->photographer);
        $attachment = $mail->rawAttachments[0];

        // Martes 17 de noviembre más 5 días hábiles: martes 24.
        return $notification->payout->is($payout)
            && $mail->subject === "Liquidamos tus ventas: recibirás {$receives}"
            && in_array('Liquidamos tus ventas hasta el corte del 17 de noviembre de 2026.', $mail->introLines, true)
            && in_array('Ganaste '.Money::format($payout->amount).'; descontamos '.Money::format($payout->transfer_fee).' por costos de transferencia y gestión del pago.', $mail->introLines, true)
            && in_array("Te transferimos {$receives} a tu Nequi terminado en {$last4} a más tardar el martes 24 de noviembre. Cuando lo hagamos te llega otro correo con la referencia.", $mail->introLines, true)
            && $attachment['name'] === 'liquidacion-2026-11-17.pdf'
            && $attachment['options']['mime'] === 'application/pdf'
            && str_starts_with($attachment['data'], '%PDF')
            && $mail->actionUrl === route('dashboard');
    });

    // El organizador no está aprobado: su comisión espera al siguiente corte, sin correo.
    expect(settlementShare($this->event->organizer, $this->event))->toBeGreaterThan(0);
    Notification::assertNotSentTo($this->event->organizer, PayoutSettled::class);
});

test('settling now, all events or one, also sends the summary', function (string $route) {
    settlementOrder($this->event, settlementPhoto($this->enrollment));

    $this->actingAs($this->super)
        ->post($route === 'event' ? route('admin.sales.events.release', $this->event) : route('admin.payouts.settle'))
        ->assertSessionHasNoErrors();

    Notification::assertSentToTimes($this->photographer, PayoutSettled::class, 1);
})->with(['all', 'event']);

test('the summary has each event and role, the transfer fee, what the person receives and by when', function () {
    PlatformSetting::current()->update(['transfer_fee_bps' => 200]);
    $this->photographer->assignRole(Role::Organizer);
    OrganizerProfile::factory()->for($this->photographer)->approved()->create();
    $this->event->update(['name' => 'Media Maratón de Villavicencio', 'event_date' => '2026-11-08']);
    $own = Event::factory()->published(['upload_deadline' => now()->subDays(2)->endOfDay()])->create([
        'name' => 'Ciclovía Nocturna',
        'event_date' => '2026-11-14',
        'organizer_id' => $this->photographer->id,
    ]);
    $ownEnrollment = EventPhotographer::factory()->for($own)->for($this->photographer, 'photographer')->create();
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    settlementOrder($own, settlementPhoto($ownEnrollment));

    app(RunSettlement::class)->handle(SettlementKind::All, $this->super);

    $payout = Payout::query()->whereBelongsTo($this->photographer, 'beneficiary')->sole();
    $data = SettlementStatement::data($payout);
    $last4 = substr($this->photographer->payoutAccount->details['phone'], -4);

    // Por fecha del evento y, en cada uno, primero el fotógrafo.
    expect(collect($data['lines'])->map(fn (array $line) => [$line['event'], $line['role'], $line['photos'], $line['packages']])->all())->toBe([
        ['Media Maratón de Villavicencio', 'Fotógrafo', 1, 0],
        ['Ciclovía Nocturna', 'Organizador', 1, 0],
        ['Ciclovía Nocturna', 'Fotógrafo', 1, 0],
    ])->and($payout->lines->sum('amount'))->toBe($payout->amount)
        ->and($data['amount'])->toBe(Money::format($payout->amount))
        ->and($data['transferFee'])->toBe(Money::format($payout->transfer_fee))
        ->and($data['transferAmount'])->toBe(Money::format($payout->transferAmount()))
        ->and($data['destination'])->toBe("Nequi terminado en {$last4}")
        ->and($data['payBy'])->toBe('martes 24 de noviembre de 2026')
        ->and($data['kind'])->toBe('Liquidar ahora (todos los eventos)');

    expect(view('pdf.settlement-statement', $data)->render())
        ->toContain('Media Maratón de Villavicencio')
        ->toContain('Ciclovía Nocturna')
        ->toContain('Costo de transferencia y gestión del pago')
        ->toContain('Recibes')
        ->toContain(Money::format($payout->transferAmount()))
        ->not->toContain($this->photographer->payoutAccount->details['phone']);
});

test('cancelling a payout of a cut tells the person that the balance enters the next cut', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    app(RunSettlement::class)->handle(SettlementKind::All, $this->super);
    $payout = Payout::query()->whereBelongsTo($this->photographer, 'beneficiary')->sole();
    $amount = Money::format($payout->amount);

    $this->actingAs($this->super)
        ->delete(route('admin.payouts.destroy', $payout))
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($this->photographer, PayoutCancelled::class, function (PayoutCancelled $notification) use ($amount) {
        $mail = $notification->toMail($this->photographer);

        return $mail->subject === "Cancelamos tu liquidación de {$amount}"
            && in_array("Cancelamos tu liquidación de {$amount} del corte del 17 de noviembre, antes de transferirla.", $mail->introLines, true)
            && in_array('Ese saldo sigue siendo tuyo y entra al próximo corte, el 30 de noviembre.', $mail->introLines, true)
            && $mail->actionUrl === route('dashboard');
    });
});

test('admins open the summary of a payout of a cut, and nobody else', function () {
    settlementOrder($this->event, settlementPhoto($this->enrollment));
    app(RunSettlement::class)->handle(SettlementKind::All, $this->super);
    $payout = Payout::query()->whereBelongsTo($this->photographer, 'beneficiary')->sole();
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $response = $this->actingAs($admin)
        ->get(route('admin.payouts.statement', $payout))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="liquidacion-2026-11-17.pdf"');

    expect($response->getContent())->toStartWith('%PDF');

    $this->actingAs($this->photographer)->get(route('admin.payouts.statement', $payout))->assertForbidden();

    // Las de antes de los cortes (1.42) no tienen resumen.
    $payout->forceFill(['settlement_run_id' => null])->save();
    $this->actingAs($admin)->get(route('admin.payouts.statement', $payout))->assertNotFound();
});
