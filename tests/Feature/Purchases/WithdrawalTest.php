<?php

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Actions\Sales\SettleSales;
use App\Enums\BeneficiaryType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SurplusReason;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\PhotoDownload;
use App\Models\User;
use App\Notifications\OrderWithdrawn;
use App\Notifications\SurplusPaymentRefunded;
use App\Payments\PaymentUpdate;
use App\Policies\OrderPolicy;
use App\Support\Media;
use App\Support\PhotoSales;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Retracto (§9, decisión 23, tarea 1.19c): el comprador deshace una orden
 * pagada durante los 5 días hábiles siguientes al pago, si no descargó
 * ninguna de sus fotos. Se le devuelve todo a mano, desde Devoluciones.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}",
    );

    // Pagada el martes 13 de octubre de 2026: el plazo vence el martes 20 al final del día.
    $this->travelTo(CarbonImmutable::parse('2026-10-13 10:00', 'America/Bogota'));

    $this->event = Event::factory()->published()->create();
    $this->photographer = EventPhotographer::factory()->for($this->event)->create();
    $this->buyer = User::factory()->create();
});

function withdrawalPhoto(EventPhotographer $enrollment, ?string $bib = null): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);

    if ($bib !== null) {
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);
    }

    return $photo;
}

/**
 * Una orden del comprador pagada en la pasarela de prueba, como en
 * producción (un intento aprobado), y registrada en el libro.
 *
 * @param  list<Photo|string>  $items
 */
function withdrawalOrder(User $buyer, Event $event, array $items): Order
{
    $lines = array_map(fn (Photo|string $item): array => $item instanceof Photo
        ? ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => 12000]
        : ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => 40000], $items);

    $order = Order::factory()->for($event)->create([
        'buyer_id' => $buyer->id,
        'buyer_email' => $buyer->email,
        'subtotal' => array_sum(array_column($lines, 'price')),
    ]);
    $order->items()->createMany($lines);
    $payment = Payment::factory()->for($order)->create();

    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate($payment->reference, 'tx-'.$payment->id, PaymentStatus::Approved, $order->subtotal * 100, 'COP', 'NEQUI', []));
    app(RecordSale::class)->handle($order->refresh());

    return $order->refresh();
}

function withdraw(Order $order): TestResponse
{
    return test()->actingAs($order->buyer)->from(route('orders.show', $order))->post(route('orders.withdraw', $order));
}

test('the paid order offers the withdrawal until the fifth business day', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    $this->actingAs($this->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.withdrawal.endsAt', '2026-10-20T23:59:59-05:00')
            ->where('order.withdrawn', null));
});

test('the buyer undoes the order: it loses its photos, its parts and is left to refund', function () {
    $photo = withdrawalPhoto($this->photographer);
    $order = withdrawalOrder($this->buyer, $this->event, [$photo]);
    expect(LedgerEntry::query()->count())->toBeGreaterThan(0);

    withdraw($order)
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Deshiciste la compra. Te devolvemos todo lo que pagaste.']);

    $order->refresh();
    $payment = $order->payments()->first();

    expect($order->status)->toBe(OrderStatus::Refunded)
        ->and($order->withdrawn_at)->not->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(0)
        ->and($payment->surplus_reason)->toBe(SurplusReason::Withdrawal)
        ->and($payment->isRefundDue())->toBeTrue()
        ->and(PhotoSales::query()->count())->toBe(0);

    $this->get(route('orders.download', [$order, $photo]))->assertNotFound();
    $this->get(route('purchases.download', $photo))->assertNotFound();
    $this->get(route('purchases.show', $this->event->slug))->assertNotFound();

    $this->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'refunded')
            ->where('order.withdrawal', null)
            ->where('order.withdrawn.amount', 12000)
            ->where('order.withdrawn.refundedAt', null)
            ->where('order.chargedUnpaid', false)
            ->where('order.canPay', false)
            ->where('order.surplusPayments', [])
            ->where('purchase', null));
});

test('the buyer gets an email with what is refunded and how', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    withdraw($order);

    Notification::assertSentToTimes($this->buyer, OrderWithdrawn::class, 1);
    Notification::assertSentTo($this->buyer, OrderWithdrawn::class, function (OrderWithdrawn $notification) use ($order) {
        $mail = $notification->toMail($this->buyer);

        return $mail->subject === "Deshiciste tu compra de {$this->event->name}"
            && in_array("Deshiciste la orden {$order->id} ({$this->event->name}). Sus fotos ya no están disponibles para descargar.", $mail->introLines, true)
            && in_array('Te devolvemos $12.000, todo lo que pagaste, por el mismo medio de pago, en máximo 30 días. Te escribimos cuando esté hecho.', $mail->introLines, true);
    });
});

test('a download is recorded and the order can no longer be undone', function () {
    $photo = withdrawalPhoto($this->photographer);
    $order = withdrawalOrder($this->buyer, $this->event, [$photo]);

    $this->actingAs($this->buyer)->get(route('orders.download', [$order, $photo]))->assertRedirect();

    expect(PhotoDownload::query()->where('order_id', $order->id)->where('photo_id', $photo->id)->count())->toBe(1);

    $this->get(route('orders.show', $order))->assertInertia(fn (Assert $page) => $page->where('order.withdrawal', null));

    withdraw($order)->assertSessionHasErrors(['withdrawal' => 'Ya descargaste una foto de esta orden, así que ya no se puede deshacer.']);

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and(LedgerEntry::query()->count())->toBeGreaterThan(0);
    Notification::assertNotSentTo($this->buyer, OrderWithdrawn::class);
});

test('a download from my purchases counts in every order that covers the photo, once', function () {
    $photo = withdrawalPhoto($this->photographer, '612');
    $single = withdrawalOrder($this->buyer, $this->event, [$photo]);
    $package = withdrawalOrder($this->buyer, $this->event, ['612']);
    $other = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    $this->actingAs($this->buyer)->get(route('purchases.download', $photo))->assertRedirect();
    $this->actingAs($this->buyer)->get(route('purchases.download', $photo))->assertRedirect();

    expect(PhotoDownload::query()->orderBy('order_id')->pluck('order_id')->all())->toBe([$single->id, $package->id])
        ->and($single->canBeWithdrawn())->toBeFalse()
        ->and($package->canBeWithdrawn())->toBeFalse()
        ->and($other->canBeWithdrawn())->toBeTrue();
});

test('the order can be undone until the end of the last business day', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    $this->travelTo(CarbonImmutable::parse('2026-10-20 23:59:58', 'America/Bogota'));

    withdraw($order)->assertSessionHasNoErrors();

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded);
});

test('after the period the order can no longer be undone', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    $this->travelTo(CarbonImmutable::parse('2026-10-21 00:00:00', 'America/Bogota'));

    $this->actingAs($this->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('order.withdrawal', null));

    withdraw($order)->assertSessionHasErrors(['withdrawal' => 'El plazo para deshacer esta compra terminó el 20 de octubre.']);

    expect($order->refresh()->status)->toBe(OrderStatus::Paid);
});

test('an order that is not paid, or already undone, cannot be undone', function () {
    $pending = Order::factory()->for($this->event)->create(['buyer_id' => $this->buyer->id]);

    withdraw($pending)->assertSessionHasErrors(['withdrawal' => 'Esta orden no está pagada: no hay nada que deshacer.']);

    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);
    withdraw($order)->assertSessionHasNoErrors();
    withdraw($order)->assertSessionHasErrors('withdrawal');

    expect(Payment::query()->whereNotNull('refund_due_at')->count())->toBe(1);
    Notification::assertSentToTimes($this->buyer, OrderWithdrawn::class, 1);
});

test('only who can see the order can undo it', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    $this->post(route('orders.withdraw', $order))->assertNotFound();
    $this->actingAs(User::factory()->create())->post(route('orders.withdraw', $order))->assertNotFound();

    expect($order->refresh()->status)->toBe(OrderStatus::Paid);
});

test('the browser that created the order can undo it without signing in', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    $this->withSession([OrderPolicy::SESSION_KEY => [$order->id]])
        ->post(route('orders.withdraw', $order))
        ->assertRedirect(route('orders.show', $order));

    expect($order->refresh()->status)->toBe(OrderStatus::Refunded);
});

test('an undone package is never settled', function () {
    withdrawalPhoto($this->photographer, '612');
    $order = withdrawalOrder($this->buyer, $this->event, ['612']);
    $item = $order->items()->first();
    expect(LedgerEntry::query()->whereNull('beneficiary_id')->where('beneficiary_type', BeneficiaryType::Photographer)->count())->toBe(1);

    withdraw($order)->assertSessionHasNoErrors();
    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()])->save();

    app(SettlePackage::class)->handle($item);
    app(SettleSales::class)->handle();

    expect($item->refresh()->settled_at)->toBeNull()
        ->and($item->snapshots()->count())->toBe(0)
        ->and(LedgerEntry::query()->count())->toBe(0);
});

test('an undone package that was already settled takes back every part', function () {
    withdrawalPhoto($this->photographer, '612');
    $this->event->rules->forceFill(['upload_deadline' => now()->subDay()])->save();
    $order = withdrawalOrder($this->buyer, $this->event, ['612']);
    expect($order->items()->first()->settled_at)->not->toBeNull()
        // Vendido con la subida cerrada: entra ya al próximo corte (1.42).
        ->and(PhotoSales::balances(PhotoSales::ledger(BeneficiaryType::Photographer, $this->photographer->user_id))['available'])->toBeGreaterThan(0);

    withdraw($order)->assertSessionHasNoErrors();

    expect(LedgerEntry::query()->count())->toBe(0)
        ->and(PhotoSales::balances(PhotoSales::ledger(BeneficiaryType::Photographer, $this->photographer->user_id)))->toBe(['pending' => 0, 'available' => 0, 'settling' => 0, 'paid' => 0])
        ->and(PhotoSales::query()->count())->toBe(0);
});

test('the undone order is refunded from refunds and the buyer is told', function () {
    $admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);
    withdraw($order);
    $payment = $order->payments()->first();

    $this->actingAs($admin)
        ->get(route('admin.refunds.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pending', 1)
            ->where('payments.0.id', $payment->id)
            ->where('payments.0.reason', 'withdrawal')
            ->where('payments.0.charged', ['cents' => 1200000, 'currency' => 'COP'])
            ->where('payments.0.order.status', 'refunded'));

    $this->actingAs($admin)
        ->post(route('admin.payments.refund', $payment), ['reference' => 'NEQUI 5521', 'refunded_on' => today()->toDateString()])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($this->buyer, SurplusPaymentRefunded::class, function (SurplusPaymentRefunded $notification) {
        return in_array('Deshiciste la compra dentro del plazo del retracto, así que te devolvimos todo lo que pagaste.', $notification->toMail($this->buyer)->introLines, true);
    });

    $this->actingAs($this->buyer)
        ->get(route('orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('order.withdrawn.refundedAt', fn (?string $at) => $at !== null));
});

test('the book leaves out the undone order and tells the gateway fee the platform absorbed', function () {
    $admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
    $kept = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);
    $undone = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);
    withdraw($undone);

    $this->actingAs($admin)
        ->get(route('admin.finances.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('book.collected', $kept->subtotal)
            ->where('book.difference', 0)
            ->where('book.withdrawals', ['orders' => 1, 'gatewayFees' => $undone->gateway_fee]));

    $this->actingAs($admin)
        ->get(route('admin.orders.show', $undone))
        ->assertInertia(fn (Assert $page) => $page
            ->where('order.status', 'refunded')
            ->where('order.withdrawnAt', fn (?string $at) => $at !== null)
            ->where('items.0.entries', []));
});

test('a payment approved after the order was undone is marked to refund', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);
    withdraw($order);
    $late = Payment::factory()->for($order)->create();

    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate($late->reference, 'tx-late', PaymentStatus::Approved, $order->subtotal * 100, 'COP', 'PSE', []));

    expect($late->refresh()->surplus_reason)->toBe(SurplusReason::Duplicate)
        ->and($order->refresh()->status)->toBe(OrderStatus::Refunded);
});

test('an order is undone only when refunded', function () {
    $order = withdrawalOrder($this->buyer, $this->event, [withdrawalPhoto($this->photographer)]);

    expect(fn () => $order->forceFill(['withdrawn_at' => now()])->save())->toThrow(QueryException::class);
});

test('the terms explain the withdrawal', function () {
    $this->get(route('legal.terms'))->assertOk();

    expect(file_get_contents(resource_path('js/pages/public/legal/terms.tsx')))->toContain('id="retracto"');
});
