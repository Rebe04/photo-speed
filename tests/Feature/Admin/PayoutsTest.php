<?php

use App\Actions\Payouts\PreparePayout;
use App\Actions\Sales\RecordSale;
use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrganizerProfile;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\PayoutPaid;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Libro contable, saldos y liquidaciones del admin (§3.4, tarea 1.18).
 */

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
    // Sin costo de transferencia, salvo en sus propios tests (1.39, al final).
    PlatformSetting::current()->update(['transfer_fee_bps' => 0]);
});

/**
 * Una parte del libro para el usuario, en el ítem de una orden pagada. Los
 * días son los que faltan para que se pueda liquidar: negativos, ya pasó la
 * retención.
 */
function payoutEntry(?User $beneficiary, int $amount, int $days = -1, BeneficiaryType $type = BeneficiaryType::Photographer): LedgerEntry
{
    $order = Order::factory()->paid()->create();
    $item = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => $order->subtotal]);

    return $item->ledgerEntries()->create([
        'beneficiary_type' => $beneficiary === null ? BeneficiaryType::Platform : $type,
        'beneficiary_id' => $beneficiary?->id,
        'amount' => $amount,
        'status' => LedgerEntryStatus::Pending,
        'available_at' => now()->addDays($days),
    ]);
}

/**
 * Un fotógrafo verificado que además organiza, aprobado, con su cuenta de pago.
 */
function payoutBeneficiary(PayoutMethod $method = PayoutMethod::Nequi): User
{
    $user = User::factory()->withIdentity()->create()->assignRole([Role::Athlete, Role::Photographer, Role::Organizer]);
    PhotographerProfile::factory()->for($user)->verified()->create();
    OrganizerProfile::factory()->for($user)->approved()->create();
    $factory = PayoutAccount::factory()->for($user);

    ($method === PayoutMethod::BankTransfer ? $factory->bankTransfer() : $factory)->create();

    return $user;
}

function preparePayout(User $beneficiary): Payout
{
    return app(PreparePayout::class)->handle($beneficiary, User::role(Role::Admin)->firstOrFail());
}

test('the hourly release marks as available the parts whose hold ended', function () {
    $user = payoutBeneficiary();
    $due = payoutEntry($user, 1000, days: -1);
    $held = payoutEntry($user, 2000, days: 2);
    $platform = payoutEntry(null, 500, days: -1);

    $this->artisan('ledger:release')->assertSuccessful();

    expect($due->fresh()->status)->toBe(LedgerEntryStatus::Available)
        ->and($held->fresh()->status)->toBe(LedgerEntryStatus::Pending)
        ->and($platform->fresh()->status)->toBe(LedgerEntryStatus::Available);

    $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'ledger:release'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 * * * *');
});

test('a payout reserves every available part of the person, as photographer and as organizer', function () {
    $user = payoutBeneficiary(PayoutMethod::BankTransfer);
    $photo = payoutEntry($user, 8000);
    $commission = payoutEntry($user, 550, type: BeneficiaryType::Organizer);
    $held = payoutEntry($user, 3000, days: 3);
    $someoneElse = payoutEntry(payoutBeneficiary(), 9000);
    $platform = payoutEntry(null, 1500);

    $payout = preparePayout($user);

    expect($payout->status)->toBe(PayoutStatus::Draft)
        ->and($payout->amount)->toBe(8550)
        ->and($payout->method)->toBe(PayoutMethod::BankTransfer)
        ->and($payout->destination)->toBe($user->payoutAccount->details)
        ->and($payout->created_by)->toBe($this->admin->id)
        ->and($payout->ledgerEntries()->pluck('id')->sort()->values()->all())->toBe([$photo->id, $commission->id])
        ->and($photo->fresh()->status)->toBe(LedgerEntryStatus::Available)
        ->and($held->fresh()->payout_id)->toBeNull()
        ->and($someoneElse->fresh()->payout_id)->toBeNull()
        ->and($platform->fresh()->payout_id)->toBeNull();
});

test('the destination of a payout does not change when the person changes the payout account', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $payout = preparePayout($user);
    $before = $payout->destination;

    $user->payoutAccount->update(['details' => [...$before, 'phone' => '3009998877']]);

    expect($payout->fresh()->destination)->toBe($before);
});

test('parts released after preparing a payout wait for the next one', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $later = payoutEntry($user, 2000, days: 1);
    $payout = preparePayout($user);

    $this->travel(2)->days();

    expect($payout->fresh()->amount)->toBe(8000)
        ->and($later->fresh()->payout_id)->toBeNull();
});

test('a payout cannot be prepared without a payout account, without balance or twice', function (Closure $setup, string $message) {
    $user = $setup();

    $payouts = Payout::query()->count();

    expect(fn () => preparePayout($user))->toThrow(ValidationException::class, $message)
        ->and(Payout::query()->count())->toBe($payouts);
})->with([
    'no payout account' => [function () {
        $user = User::factory()->create()->assignRole(Role::Photographer);
        payoutEntry($user, 8000);

        return $user;
    }, 'Esta persona todavía no tiene cuenta de pago.'],
    'only held parts' => [function () {
        $user = payoutBeneficiary();
        payoutEntry($user, 8000, days: 2);

        return $user;
    }, 'Esta persona no tiene saldo disponible para pagar.'],
    'photographer not verified' => [function () {
        $user = payoutBeneficiary();
        $user->photographerProfile->forceFill(['verified_at' => null])->save();
        payoutEntry($user, 8000);

        return $user;
    }, 'Esta persona todavía no está verificada.'],
    'organizer not approved' => [function () {
        $user = payoutBeneficiary();
        $user->organizerProfile->forceFill(['status' => 'pending', 'verified_at' => null])->save();
        payoutEntry($user, 8000);
        payoutEntry($user, 550, type: BeneficiaryType::Organizer);

        return $user;
    }, 'Esta persona todavía no está verificada.'],
    'already prepared' => [function () {
        $user = payoutBeneficiary();
        payoutEntry($user, 8000);
        preparePayout($user);
        payoutEntry($user, 1000);

        return $user;
    }, 'Ya hay una liquidación preparada para esta persona.'],
]);

test('the admin prepares a payout, registers the transfer and the person gets an email', function () {
    $user = payoutBeneficiary();
    $entry = payoutEntry($user, 8000);

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.store', $user))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.finances.beneficiaries.show', $user));

    $payout = Payout::query()->sole();
    $this->freezeSecond();

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.pay', $payout), ['reference' => ' NEQ-2026-1 ', 'paid_on' => now()->toDateString()])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.finances.beneficiaries.show', $user));

    $payout->refresh();

    expect($payout->status)->toBe(PayoutStatus::Paid)
        ->and($payout->reference)->toBe('NEQ-2026-1')
        ->and($payout->paid_at->equalTo(now()))->toBeTrue()
        ->and($payout->paid_by)->toBe($this->admin->id)
        ->and($entry->fresh()->status)->toBe(LedgerEntryStatus::Paid);

    Notification::assertSentTo($user, PayoutPaid::class, function (PayoutPaid $notification) use ($user) {
        $mail = $notification->toMail($user);
        $last4 = substr($user->payoutAccount->details['phone'], -4);

        return $mail->subject === 'Te pagamos $8.000'
            && in_array("Te enviamos \$8.000 a tu Nequi terminado en {$last4}.", $mail->introLines, true)
            && str_contains(implode(' ', $mail->introLines), 'Referencia: NEQ-2026-1.')
            && $mail->actionUrl === route('dashboard');
    });

    // Lo ve como pagado en su panel (1.17).
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('balances', ['pending' => 0, 'available' => 0, 'paid' => 8000]));
});

test('a transfer made on an earlier day is registered on that day', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $payout = preparePayout($user);
    $this->travel(2)->days();

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.pay', $payout), ['reference' => 'TR-9', 'paid_on' => now()->subDays(2)->toDateString()])
        ->assertSessionHasNoErrors();

    expect($payout->fresh()->paid_at->toDateTimeString())->toBe(now()->subDays(2)->setTime(12, 0)->toDateTimeString());
});

test('the transfer needs a reference and a date that is not in the future', function (array $payload, string $field) {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $payout = preparePayout($user);

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.pay', $payout), [...['reference' => 'TR-1', 'paid_on' => now()->toDateString()], ...$payload])
        ->assertSessionHasErrors($field);

    expect($payout->fresh()->status)->toBe(PayoutStatus::Draft);
    Notification::assertNothingSent();
})->with([
    'no reference' => [['reference' => '  '], 'reference'],
    'future date' => [['paid_on' => now()->addDay()->toDateString()], 'paid_on'],
    'not a date' => [['paid_on' => 'ayer'], 'paid_on'],
]);

test('a paid payout cannot be registered again or cancelled', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $payout = preparePayout($user);
    $pay = fn () => $this->actingAs($this->admin)->post(route('admin.payouts.pay', $payout), ['reference' => 'TR-1', 'paid_on' => now()->toDateString()]);

    $pay()->assertSessionHasNoErrors();
    $pay()->assertSessionHasErrors('payout');
    $this->actingAs($this->admin)->delete(route('admin.payouts.destroy', $payout))->assertSessionHasErrors('payout');

    expect($payout->fresh()->status)->toBe(PayoutStatus::Paid);
    Notification::assertSentToTimes($user, PayoutPaid::class, 1);
});

test('cancelling a prepared payout frees its parts', function () {
    $user = payoutBeneficiary();
    $entry = payoutEntry($user, 8000);
    $payout = preparePayout($user);

    $this->actingAs($this->admin)
        ->delete(route('admin.payouts.destroy', $payout))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.finances.beneficiaries.show', $user));

    expect(Payout::query()->count())->toBe(0)
        ->and($entry->fresh()->payout_id)->toBeNull()
        ->and(preparePayout($user)->amount)->toBe(8000);
});

test('the finances show the balances of each person, the most to pay first', function () {
    $ana = payoutBeneficiary();
    $ana->forceFill(['name' => 'Ana'])->save();
    payoutEntry($ana, 1000);
    payoutEntry($ana, 4000, days: 2);
    $beto = User::factory()->create(['name' => 'Beto'])->assignRole(Role::Organizer);
    payoutEntry($beto, 9000, type: BeneficiaryType::Organizer);
    $carla = payoutBeneficiary();
    $carla->forceFill(['name' => 'Carla'])->save();
    payoutEntry($carla, 7000);
    $draft = preparePayout($carla);
    payoutEntry(null, 2500);

    $this->actingAs($this->admin)
        ->get(route('admin.finances.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/finances/index')
            ->where('totals', ['pending' => 4000, 'available' => 10000, 'reserved' => 7000, 'paid' => 0])
            ->where('drafts', [[
                'id' => $draft->id,
                'amount' => 7000,
                'transferAmount' => 7000,
                'createdAt' => $draft->created_at->toIso8601String(),
                'beneficiary' => ['id' => $carla->id, 'name' => 'Carla'],
            ]])
            ->has('beneficiaries', 3)
            ->where('beneficiaries.0.name', 'Beto')
            ->where('beneficiaries.0.isOrganizer', true)
            ->where('beneficiaries.0.isPhotographer', false)
            ->where('beneficiaries.0.hasPayoutAccount', false)
            ->where('beneficiaries.0.verified', false)
            ->where('beneficiaries.1.verified', true)
            ->where('beneficiaries.0.balances', ['pending' => 0, 'available' => 9000, 'reserved' => 0, 'paid' => 0])
            ->where('beneficiaries.1.name', 'Ana')
            ->where('beneficiaries.1.balances', ['pending' => 4000, 'available' => 1000, 'reserved' => 0, 'paid' => 0])
            ->where('beneficiaries.2.name', 'Carla')
            ->where('beneficiaries.2.hasPayoutAccount', true)
            ->where('beneficiaries.2.balances', ['pending' => 0, 'available' => 0, 'reserved' => 7000, 'paid' => 0]));
});

test('the book balances what was collected with the gateway and the parts', function () {
    $event = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create();
    $enrollment = EventPhotographer::factory()->for($event)->create();
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
    BibDetection::factory()->for($photo)->create(['bib_number' => '612']);

    // Una foto suelta y un paquete que todavía no se reparte.
    $order = Order::factory()->for($event)->paid()->create(['subtotal' => $event->rules->photo_price + $event->rules->package_price]);
    $order->items()->createMany([
        ['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => $event->rules->photo_price],
        ['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => $event->rules->package_price],
    ]);
    app(RecordSale::class)->handle($order);

    // Una orden pagada que OrderPaid todavía no registra.
    $pending = Order::factory()->for($event)->paid()->create(['subtotal' => $event->rules->photo_price]);
    $pending->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => $event->rules->photo_price]);

    $parts = fn (BeneficiaryType $type, bool $assigned = true) => (int) LedgerEntry::query()
        ->where('beneficiary_type', $type)
        ->when($type === BeneficiaryType::Photographer, fn ($entries) => $assigned ? $entries->whereNotNull('beneficiary_id') : $entries->whereNull('beneficiary_id'))
        ->sum('amount');

    $this->actingAs($this->admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('book', [
                'collected' => $order->subtotal,
                'gateway' => $order->gateway_fee,
                'platform' => $parts(BeneficiaryType::Platform),
                'organizers' => $parts(BeneficiaryType::Organizer),
                'photographers' => $parts(BeneficiaryType::Photographer),
                'unassigned' => $parts(BeneficiaryType::Photographer, assigned: false),
                'difference' => 0,
                'unrecordedOrders' => 1,
                'withdrawals' => ['orders' => 0, 'gatewayFees' => 0],
                'transferFees' => 0,
            ]));

    expect($parts(BeneficiaryType::Photographer, assigned: false))->toBeGreaterThan(0);

    // Un error en el libro se ve como diferencia.
    LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Platform)->first()->increment('amount', 7);

    $this->actingAs($this->admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page->where('book.difference', -7));
});

test('the ledger of a person shows the full payout account, the prepared payout, the paid ones and each part', function () {
    $user = payoutBeneficiary(PayoutMethod::BankTransfer);
    $old = payoutEntry($user, 3000);
    $paid = preparePayout($user);
    $this->actingAs($this->admin)->post(route('admin.payouts.pay', $paid), ['reference' => 'TR-1', 'paid_on' => now()->toDateString()]);
    $reserved = payoutEntry($user, 8000);
    $draft = preparePayout($user);
    $held = payoutEntry($user, 2000, days: 3, type: BeneficiaryType::Organizer);
    $details = $user->payoutAccount->details;

    $this->actingAs($this->admin)
        ->get(route('admin.finances.beneficiaries.show', $user))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/finances/beneficiary')
            ->where('person.id', $user->id)
            ->where('verified', true)
            ->where('person.document', $user->document_type->label().' '.$user->document_number)
            ->where('payoutAccount.number', $details['account_number'])
            ->where('payoutAccount.bank', 'Bancolombia')
            ->where('balances', ['pending' => 2000, 'available' => 0, 'reserved' => 8000, 'paid' => 3000])
            ->where('draft.id', $draft->id)
            ->where('draft.amount', 8000)
            ->where('draft.destination.number', $details['account_number'])
            ->has('payouts', 1)
            ->where('payouts.0.reference', 'TR-1')
            ->where('payouts.0.last4', substr($details['account_number'], -4))
            ->has('entries', 3)
            ->where('entries.0.id', $held->id)
            ->where('entries.0.state', 'pending')
            ->where('entries.0.role', 'organizer')
            ->where('entries.1.id', $reserved->id)
            ->where('entries.1.state', 'reserved')
            ->where('entries.2.id', $old->id)
            ->where('entries.2.state', 'paid')
            ->where('entries.2.payoutId', $paid->id));
});

test('the payouts history lists the prepared ones first', function () {
    $ana = payoutBeneficiary();
    payoutEntry($ana, 3000);
    $paid = preparePayout($ana);
    $this->actingAs($this->admin)->post(route('admin.payouts.pay', $paid), ['reference' => 'TR-1', 'paid_on' => now()->toDateString()]);
    $beto = payoutBeneficiary();
    payoutEntry($beto, 5000);
    $draft = preparePayout($beto);

    $this->actingAs($this->admin)
        ->get(route('admin.payouts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/finances/payouts')
            ->has('payouts', 2)
            ->where('payouts.0.id', $draft->id)
            ->where('payouts.0.status', 'draft')
            ->where('payouts.1.id', $paid->id)
            ->where('payouts.1.reference', 'TR-1'));
});

test('only the admin sees the finances and handles payouts', function (array $roles) {
    $user = User::factory()->create()->assignRole($roles);
    $beneficiary = payoutBeneficiary();
    payoutEntry($beneficiary, 8000);
    $payout = preparePayout($beneficiary);

    $this->actingAs($user)->get(route('admin.finances.index'))->assertForbidden();
    $this->actingAs($user)->get(route('admin.finances.beneficiaries.show', $beneficiary))->assertForbidden();
    $this->actingAs($user)->get(route('admin.payouts.index'))->assertForbidden();
    $this->actingAs($user)->post(route('admin.payouts.store', $beneficiary))->assertForbidden();
    $this->actingAs($user)->post(route('admin.payouts.pay', $payout), ['reference' => 'TR-1', 'paid_on' => now()->toDateString()])->assertForbidden();
    $this->actingAs($user)->delete(route('admin.payouts.destroy', $payout))->assertForbidden();

    expect($payout->fresh()->status)->toBe(PayoutStatus::Draft);
})->with([
    'photographer' => [[Role::Athlete, Role::Photographer]],
    'organizer' => [[Role::Athlete, Role::Organizer]],
    'athlete' => [[Role::Athlete]],
]);

/**
 * Un paquete pagado ya, con la subida abierta 20 días, y el organizador
 * aprobado con cuenta de pago: $40.000 con $1.000 de pasarela, así que el
 * organizador (5 %) recibe $1.950.
 */
function payoutPackage(): OrderItem
{
    $event = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create();
    $event->rules->forceFill(['upload_deadline' => now()->addDays(20)])->save();
    OrganizerProfile::factory()->for($event->organizer)->approved()->create();
    PayoutAccount::factory()->for($event->organizer)->create();

    $order = Order::factory()->for($event)->paid()->create(['subtotal' => 40000]);
    $order->forceFill(['gateway_fee' => 1000])->save();
    $item = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 40000]);
    app(RecordSale::class)->handle($order);

    return $item;
}

test('the organizer commission for a package is paid after the hold, without waiting for the package to be settled', function () {
    // Ya no hay paquetes sin fotos que devolver (1.15c): la comisión no se retiene.
    $item = payoutPackage();
    $organizer = $item->order->event->organizer;

    // A su fecha de liberación, no a un número fijo de días: con festivos el
    // retracto puede vencer después de la retención.
    $this->travelTo($item->ledgerEntries()->where('beneficiary_id', $organizer->id)->sole()->available_at->addMinute());
    $this->artisan('ledger:release')->assertSuccessful();

    expect($item->fresh()->settled_at)->toBeNull()
        ->and(preparePayout($organizer)->amount)->toBe(1950);

    $this->actingAs($organizer)
        ->get(route('organizer.events.sales.index', $item->order->event))
        ->assertInertia(fn (Assert $page) => $page->where('commission.available', 1950));
});

test('an admin does not handle their own payout', function () {
    $this->admin->assignRole(Role::Photographer);
    PhotographerProfile::factory()->for($this->admin)->verified()->create();
    PayoutAccount::factory()->for($this->admin)->create();
    payoutEntry($this->admin, 8000);

    $this->actingAs($this->admin)->post(route('admin.payouts.store', $this->admin))->assertForbidden();

    $this->actingAs($this->admin)
        ->get(route('admin.finances.beneficiaries.show', $this->admin))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

    // Otro admin la prepara; el mismo no la registra ni la cancela.
    $other = User::factory()->create()->assignRole(Role::Admin);
    $this->actingAs($other)->post(route('admin.payouts.store', $this->admin))->assertSessionHasNoErrors();
    $payout = Payout::query()->sole();

    $this->actingAs($this->admin)->post(route('admin.payouts.pay', $payout), ['reference' => 'TR-1', 'paid_on' => now()->toDateString()])->assertForbidden();
    $this->actingAs($this->admin)->delete(route('admin.payouts.destroy', $payout))->assertForbidden();

    expect($payout->fresh()->status)->toBe(PayoutStatus::Draft)
        ->and($payout->created_by)->toBe($other->id);
});

test('the hourly release leaves reserved and paid parts alone', function () {
    $user = payoutBeneficiary();
    $paidEntry = payoutEntry($user, 3000);
    $paid = preparePayout($user);
    $this->actingAs($this->admin)->post(route('admin.payouts.pay', $paid), ['reference' => 'TR-1', 'paid_on' => now()->toDateString()]);
    $reserved = payoutEntry($user, 8000);
    preparePayout($user);

    $this->artisan('ledger:release')->assertSuccessful();

    expect($paidEntry->fresh()->status)->toBe(LedgerEntryStatus::Paid)
        ->and($reserved->fresh()->status)->toBe(LedgerEntryStatus::Available)
        ->and($reserved->fresh()->payout_id)->not->toBeNull();
});

test('the email of a bank transfer names the bank and the last digits of the account', function () {
    $user = payoutBeneficiary(PayoutMethod::BankTransfer);
    payoutEntry($user, 8000);
    $payout = preparePayout($user);

    $this->actingAs($this->admin)->post(route('admin.payouts.pay', $payout), ['reference' => 'TR-7', 'paid_on' => now()->toDateString()]);

    Notification::assertSentTo($user, PayoutPaid::class, function (PayoutPaid $notification) use ($user) {
        $last4 = substr($user->payoutAccount->details['account_number'], -4);

        return in_array("Te transferimos \$8.000 a tu cuenta de Bancolombia terminada en {$last4}.", $notification->toMail($user)->introLines, true);
    });
});

test('the transfer cannot be registered before the day the payout was prepared', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $payout = preparePayout($user);

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.pay', $payout), ['reference' => 'TR-1', 'paid_on' => now()->subDay()->toDateString()])
        ->assertSessionHasErrors('paid_on');
});

test('the database keeps one draft per person and a payout with parts cannot be deleted', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 8000);
    $payout = preparePayout($user);
    $copy = $payout->replicate();

    expect(fn () => $copy->save())->toThrow(QueryException::class)
        ->and(fn () => DB::table('payouts')->where('id', $payout->id)->delete())->toThrow(QueryException::class);
});

/*
 * Costo de transferencia (§3.4, tarea 1.39): el 2% de cada liquidación,
 * hasta $8.000, para la plataforma. El fotógrafo solo lo ve en el correo
 * del pago.
 */

test('the transfer cost is 2% of the payout, rounded down, up to $8.000', function (int $amount, int $fee) {
    $settings = PlatformSetting::current();
    $settings->forceFill(['transfer_fee_bps' => 200, 'transfer_fee_cap' => 8000]);

    expect($settings->transferFee($amount))->toBe($fee);
})->with([
    [50000, 1000],
    [150000, 3000],
    [400000, 8000],
    [1500000, 8000],
    [12345, 246],
    [49, 0],
    [0, 0],
]);

test('the draft keeps its transfer cost even if the cost changes later', function () {
    PlatformSetting::current()->update(['transfer_fee_bps' => 200, 'transfer_fee_cap' => 8000]);
    $user = payoutBeneficiary();
    payoutEntry($user, 100000);
    payoutEntry($user, 50000, type: BeneficiaryType::Organizer);

    $payout = preparePayout($user);

    // Sobre la liquidación entera, como fotógrafo y como organizador.
    expect($payout->amount)->toBe(150000)
        ->and($payout->transfer_fee)->toBe(3000)
        ->and($payout->transferAmount())->toBe(147000);

    PlatformSetting::current()->update(['transfer_fee_bps' => 500]);

    expect($payout->fresh()->transfer_fee)->toBe(3000);

    $this->actingAs($this->admin)
        ->get(route('admin.finances.beneficiaries.show', $user))
        ->assertInertia(fn (Assert $page) => $page
            ->where('draft.amount', 150000)
            ->where('draft.transferFee', 3000)
            ->where('draft.transferAmount', 147000));
});

test('the payment email tells the transfer cost, and the panel of the photographer does not change', function () {
    PlatformSetting::current()->update(['transfer_fee_bps' => 200, 'transfer_fee_cap' => 8000]);
    $user = payoutBeneficiary();
    payoutEntry($user, 150000);
    $payout = preparePayout($user);

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.pay', $payout), ['reference' => 'NEQ-1', 'paid_on' => now()->toDateString()])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($user, PayoutPaid::class, function (PayoutPaid $notification) use ($user) {
        $mail = $notification->toMail($user);
        $last4 = substr($user->payoutAccount->details['phone'], -4);

        return $mail->subject === 'Te pagamos $147.000'
            && in_array("Te enviamos \$147.000 a tu Nequi terminado en {$last4}.", $mail->introLines, true)
            && in_array('Tu saldo disponible era de $150.000; descontamos $3.000 por costos de transferencia y gestión del pago.', $mail->introLines, true);
    });

    // Su panel sigue con lo que ganó (1.17): el costo no se muestra ahí.
    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('balances', ['pending' => 0, 'available' => 0, 'paid' => 150000]));

    // El admin ve lo retenido en Finanzas.
    $this->actingAs($this->admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page->where('book.transferFees', 3000));
});

test('without transfer cost the email says nothing about it', function () {
    $user = payoutBeneficiary();
    payoutEntry($user, 150000);
    $payout = preparePayout($user);

    expect($payout->transfer_fee)->toBe(0);

    $this->actingAs($this->admin)
        ->post(route('admin.payouts.pay', $payout), ['reference' => 'NEQ-1', 'paid_on' => now()->toDateString()]);

    Notification::assertSentTo($user, PayoutPaid::class, function (PayoutPaid $notification) use ($user) {
        $mail = $notification->toMail($user);

        return $mail->subject === 'Te pagamos $150.000'
            && ! str_contains(implode(' ', $mail->introLines), 'descontamos');
    });
});
