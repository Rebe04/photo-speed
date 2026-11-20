<?php

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Actions\Payments\ExpireOrders;
use App\Actions\Sponsorship\PriceSponsorPackage;
use App\Enums\EventStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SponsorPackageStatus;
use App\Enums\SurplusReason;
use App\Models\Event;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Notifications\SponsorPackageReviewed;
use App\Notifications\SponsorReceiptSubmitted;
use App\Payments\PaymentUpdate;
use App\Support\Media;
use App\Support\Revenue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El organizador compra los paquetes de su evento patrocinado (§3.6, tarea
 * 1.28b): con los precios de Comisiones y el mínimo de la plataforma al
 * final, en línea o con el comprobante de una transferencia. El primer
 * paquete aprobado activa el modo en borrador, y el evento patrocinado no se
 * publica sin uno.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 10:00'));
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->draft = Event::factory()->for($this->organizer, 'organizer')->withCover()->withRules()
        ->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00', 'cover_credit' => 'Ana']);
});

/**
 * Lo que el formulario manda para comprar ese paquete, con el precio que ve.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sponsorPurchase(Event $event, int $photos, array $overrides = []): array
{
    $price = app(PriceSponsorPackage::class)->handle($photos);

    return ['photos' => $photos, 'quote' => PriceSponsorPackage::quote($event, $price), 'method' => 'online', 'terms' => true, ...$overrides];
}

function approveSponsorPayment(Payment $payment, ?int $cents = null): void
{
    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate(
        reference: $payment->reference,
        transactionId: 'tx-'.$payment->id,
        status: PaymentStatus::Approved,
        amountInCents: $cents ?? $payment->amount * 100,
        currency: 'COP',
        method: 'CARD',
        payload: [],
    ));
}

test('the predefined packages carry their discount, and the platform keeps its minimum at the end', function () {
    $price = app(PriceSponsorPackage::class);

    // 1.000 fotos con 5 %: $700 × 0,95.
    expect($price->handle(1000))->toBe(['photos' => 1000, 'discountBps' => 500, 'amount' => 665000, 'floored' => false])
        // «Arma tu cupo», desde 200, al precio base.
        ->and($price->handle(200))->toBe(['photos' => 200, 'discountBps' => 0, 'amount' => 140000, 'floored' => false]);

    // 5.000 con 15 % bajaría de $580 por foto después de la pasarela: se corta.
    $big = $price->handle(5000);
    $net = fn (int $amount): int => $amount - Revenue::gatewayFee($amount);

    expect($big['floored'])->toBeTrue()
        ->and($big['amount'])->toBeGreaterThan(5000 * 595)
        ->and($net($big['amount']))->toBeGreaterThanOrEqual(5000 * 580)
        ->and($net($big['amount'] - 100))->toBeLessThan(5000 * 580);

    expect(fn () => $price->handle(199))->toThrow(ValidationException::class, 'Arma tu cupo desde 200 fotos.');
});

test('the organizer pays online in draft, and the approved payment makes the event sponsored', function () {
    $this->actingAs($this->organizer)
        ->get(route('organizer.events.sponsorship.index', [$this->draft, 'fotos' => 300]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizer/events/sponsorship')
            ->where('canBuy', true)
            ->where('quote.amount', 210000)
            ->has('pricing.tiers', 3)
            ->where('pricing.tiers.0.amount', 665000));

    $response = $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000));

    $package = SponsorPackage::query()->sole();
    $payment = $package->payments()->sole();

    $response->assertRedirect(route('payments.fake.show', $payment->reference));

    expect($package->only(['photos', 'amount', 'discount_bps', 'created_by']))->toBe(['photos' => 1000, 'amount' => 665000, 'discount_bps' => 500, 'created_by' => $this->organizer->id])
        ->and($package->status)->toBe(SponsorPackageStatus::AwaitingPayment)
        ->and($payment->amount)->toBe(665000)
        ->and($payment->order_id)->toBeNull()
        ->and($payment->returnUrl())->toBe(route('organizer.events.sponsorship.index', $this->draft))
        ->and($this->draft->refresh()->sponsored)->toBeFalse();

    approveSponsorPayment($payment);

    expect($package->refresh()->status)->toBe(SponsorPackageStatus::Approved)
        ->and($this->draft->refresh()->sponsored)->toBeTrue()
        ->and($this->draft->sponsoredPhotosQuota())->toBe(1000);

    Notification::assertSentTo($this->organizer, SponsorPackageReviewed::class);

    // Un segundo pago aprobado del mismo paquete es para devolver.
    $second = $package->payments()->create(['gateway' => 'fake', 'reference' => 'p'.$package->id.'-second', 'status' => PaymentStatus::Pending, 'amount' => 665000, 'expires_at' => now()->addHour()]);
    approveSponsorPayment($second);

    expect($second->refresh()->surplus_reason)->toBe(SurplusReason::Duplicate)
        ->and($this->draft->refresh()->sponsoredPhotosQuota())->toBe(1000);
});

test('the price is the one the organizer saw, and the gateway must charge it', function () {
    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000, ['quote' => 'otro']))
        ->assertSessionHasErrors(['photos' => 'El precio cambió. Revísalo antes de pagar.']);

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000, ['terms' => false]))
        ->assertSessionHasErrors(['terms' => 'Acepta que las fotos que no uses no se devuelven.']);

    $this->actingAs($this->organizer)->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000));
    $payment = Payment::query()->sole();

    approveSponsorPayment($payment, 100);

    expect($payment->refresh()->surplus_reason)->toBe(SurplusReason::Amount)
        ->and(SponsorPackage::query()->sole()->status)->toBe(SponsorPackageStatus::AwaitingPayment)
        ->and($this->draft->refresh()->sponsored)->toBeFalse();
});

test('only the organizer of the event buys, and a published normal event does not become sponsored', function () {
    $other = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);

    $this->actingAs($other)->get(route('organizer.events.sponsorship.index', $this->draft))->assertForbidden();
    $this->actingAs($other)->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000))->assertForbidden();

    $published = Event::factory()->for($this->organizer, 'organizer')->published()->create();

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.sponsorship.index', $published))
        ->assertInertia(fn (Assert $page) => $page->where('canBuy', false));

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $published), sponsorPurchase($published, 1000))
        ->assertSessionHasErrors(['photos' => 'Solo un evento en borrador puede volverse patrocinado. Escríbenos si lo necesitas.']);

    // Uno ya patrocinado sí agranda su cupo.
    $published->forceFill(['sponsored' => true])->save();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $published), sponsorPurchase($published, 1000))
        ->assertRedirect();
});

test('by transfer the organizer uploads the receipt and the super admin approves it', function () {
    Storage::fake(Media::diskName());

    $upload = $this->actingAs($this->organizer)
        ->postJson(route('organizer.events.sponsorship.receipt-url', $this->draft), ['content_type' => 'application/pdf', 'size' => 200_000])
        ->assertOk()
        ->json();

    Storage::disk(Media::diskName())->put($upload['path'], '%PDF-1.4');

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 2500, ['method' => 'transfer', 'receipt_path' => $upload['path']]))
        ->assertRedirect(route('organizer.events.sponsorship.index', $this->draft));

    $package = SponsorPackage::query()->sole();

    expect($package->status)->toBe(SponsorPackageStatus::InReview)
        ->and($package->receipt_path)->toBe($upload['path'])
        ->and($this->draft->refresh()->sponsored)->toBeFalse();

    Notification::assertSentOnDemand(SponsorReceiptSubmitted::class);

    // Mientras tanto no se publica.
    expect($this->draft->missingForPublication())->toContain('sponsorship_pending');

    $this->actingAs($this->super)
        ->get(route('admin.sponsored.index'))
        ->assertInertia(fn (Assert $page) => $page->has('reviews', 1)->where('reviews.0.id', $package->id)->whereNot('reviews.0.receiptUrl', null));

    $this->actingAs(User::factory()->create()->assignRole(Role::Admin))
        ->post(route('admin.sponsored.packages.approve', $package))
        ->assertForbidden();

    $this->actingAs($this->super)
        ->post(route('admin.sponsored.packages.approve', $package))
        ->assertRedirect(route('admin.sponsored.index'));

    expect($package->refresh()->status)->toBe(SponsorPackageStatus::Approved)
        ->and($package->reviewed_by)->toBe($this->super->id)
        ->and($this->draft->refresh()->sponsored)->toBeTrue()
        ->and($this->draft->missingForPublication())->toBe([]);

    Notification::assertSentTo($this->organizer, SponsorPackageReviewed::class);
});

test('the super admin rejects a receipt with a reason, and a receipt of another event is not accepted', function () {
    Storage::fake(Media::diskName());
    $package = SponsorPackage::factory()->inReview()->for($this->draft)->create(['created_by' => $this->organizer->id]);

    $this->actingAs($this->super)
        ->post(route('admin.sponsored.packages.reject', $package), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->super)
        ->post(route('admin.sponsored.packages.reject', $package), ['reason' => 'El comprobante no se lee.'])
        ->assertSessionHasNoErrors();

    expect($package->refresh()->status)->toBe(SponsorPackageStatus::Rejected)
        ->and($package->rejection_reason)->toBe('El comprobante no se lee.')
        ->and($this->draft->refresh()->sponsored)->toBeFalse();

    $other = Event::factory()->for($this->organizer, 'organizer')->withRules()->create();
    $path = 'sponsor-receipts/'.$other->id.'/0b7a2a4e-6f0e-4a57-9a3e-6f1d2c3b4a5e.pdf';
    Storage::disk(Media::diskName())->put($path, 'x');

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000, ['method' => 'transfer', 'receipt_path' => $path]))
        ->assertSessionHasErrors(['receipt' => 'Sube el comprobante de la transferencia.']);
});

test('with transfers off the organizer only pays online', function () {
    PlatformSetting::current()->update(['sponsored_accepts_transfers' => false]);

    $this->actingAs($this->organizer)
        ->postJson(route('organizer.events.sponsorship.receipt-url', $this->draft), ['content_type' => 'application/pdf', 'size' => 1000])
        ->assertForbidden();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.sponsorship.store', $this->draft), sponsorPurchase($this->draft, 1000, ['method' => 'transfer', 'receipt_path' => 'x']))
        ->assertSessionHasErrors(['method' => 'Paga en línea: ya no recibimos transferencias.']);

    $this->actingAs($this->organizer)
        ->get(route('organizer.events.sponsorship.index', $this->draft))
        ->assertInertia(fn (Assert $page) => $page->where('pricing.acceptsTransfers', false)->where('pricing.transferInstructions', null));
});

test('a sponsored event is not published without an approved package', function () {
    $this->draft->forceFill(['sponsored' => true])->save();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.publish', $this->draft))
        ->assertSessionHasErrors(['sponsorship' => 'Compra un paquete de fotos antes de publicar el evento patrocinado.']);

    SponsorPackage::factory()->for($this->draft)->create();

    $this->actingAs($this->organizer)
        ->post(route('organizer.events.publish', $this->draft))
        ->assertSessionHasNoErrors();

    expect($this->draft->refresh()->status)->toBe(EventStatus::Published);
});

test('an online package that was never paid expires like an order, and a late payment still counts', function () {
    $package = SponsorPackage::factory()->awaitingPayment()->for($this->draft)->create(['created_by' => $this->organizer->id, 'amount' => 140000]);
    $payment = $package->payments()->create(['gateway' => 'fake', 'reference' => 'p'.$package->id.'-late', 'status' => PaymentStatus::Pending, 'amount' => 140000, 'expires_at' => now()->addMinutes(30)]);

    $this->travel((int) config('photospeed.order_expiry_hours') + 1)->hours();

    expect(app(ExpireOrders::class)->handle()['packages'])->toBe(1)
        ->and($package->refresh()->status)->toBe(SponsorPackageStatus::Expired);

    approveSponsorPayment($payment);

    expect($package->refresh()->status)->toBe(SponsorPackageStatus::Approved)
        ->and($this->draft->refresh()->sponsored)->toBeTrue();
});

test('the admin sets the prices of the packages in Comisiones', function () {
    $this->actingAs($this->super)
        ->put(route('admin.settings.sponsored.update'), [
            'sponsored_photo_price' => 800,
            'sponsored_min_photo_net' => 600,
            'sponsored_min_photos' => 100,
            'sponsored_tiers' => [],
            'sponsored_accepts_transfers' => true,
            'sponsored_transfer_instructions' => '',
        ])
        ->assertSessionHasErrors(['sponsored_transfer_instructions']);

    $this->actingAs($this->super)
        ->put(route('admin.settings.sponsored.update'), [
            'sponsored_photo_price' => 800,
            'sponsored_min_photo_net' => 600,
            'sponsored_min_photos' => 100,
            'sponsored_tiers' => [['photos' => 3000, 'discount_bps' => 1200]],
            'sponsored_accepts_transfers' => true,
            'sponsored_transfer_instructions' => 'Bancolombia ahorros 123',
        ])
        ->assertSessionHasNoErrors();

    expect(PlatformSetting::current()->sponsoredTiers())->toBe([['photos' => 3000, 'discount_bps' => 1200]])
        ->and(app(PriceSponsorPackage::class)->handle(100)['amount'])->toBe(80000);

    $this->actingAs($this->super)
        ->get(route('admin.settings.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('sponsored.photoPrice', 800)->where('sponsored.tiers.0.photos', 3000));
});
