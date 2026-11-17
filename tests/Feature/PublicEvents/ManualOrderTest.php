<?php

use App\Enums\BeneficiaryType;
use App\Enums\EventStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\PurchaseReady;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Orden manual (§4.3): el comprador le pagó al superadmin fuera de la
 * pasarela y el superadmin registra la compra a su nombre.
 */

beforeEach(function () {
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
    $this->event = Event::factory()->published()->create(['status' => EventStatus::Selling]);
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
    $this->photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($this->photo)->create(['bib_number' => '612']);
});

/**
 * Lleva una foto al resumen como el usuario con sesión y devuelve la respuesta.
 */
function manualSummary(Event $event, Photo $photo): TestResponse
{
    test()->post(route('events.cart.store', $event), ['items' => [['id' => "photo-{$photo->id}", 'type' => 'photo', 'photo' => $photo->id]]]);

    return test()->get(route('events.checkout.show', $event));
}

/**
 * @return array<string, mixed>
 */
function manualForm(TestResponse $summary, array $overrides = []): array
{
    $props = $summary->viewData('page')['props'];

    return [
        'email' => 'Ana@Example.com',
        'method' => 'nequi',
        'reference' => 'M123',
        'amount' => $props['total'],
        'terms' => '1',
        'quote' => $props['quote'],
        ...$overrides,
    ];
}

test('the super admin registers a paid order for the buyer outside the gateway', function () {
    Log::spy();
    $this->actingAs($this->super);
    $summary = manualSummary($this->event, $this->photo);
    $form = manualForm($summary);

    $this->post(route('events.checkout.manual', $this->event), $form)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.orders.show', Order::query()->sole()));

    $order = Order::query()->sole();
    $buyer = User::query()->where('email', 'ana@example.com')->sole();
    $payment = $order->payments()->sole();

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->buyer_id)->toBe($buyer->id)
        ->and($order->subtotal)->toBe($form['amount'])
        ->and($order->gateway)->toBe('manual')
        ->and($order->gateway_reference)->toBe('M123')
        ->and($order->gateway_fee)->toBe(0)
        ->and($buyer->hasRole(Role::Athlete))->toBeTrue()
        ->and($buyer->terms_accepted_at)->not->toBeNull()
        ->and($payment->gateway)->toBe('manual')
        ->and($payment->status)->toBe(PaymentStatus::Approved)
        ->and($payment->method)->toBe('nequi')
        ->and($payment->payload)->toEqualCanonicalizing(['reference' => 'M123', 'admin_id' => $this->super->id])
        // El camino de siempre: derecho de descarga y reparto en el libro, sin pasarela.
        ->and($order->items()->sole()->entitlement)->not->toBeNull()
        ->and((int) LedgerEntry::query()->sum('amount'))->toBe($order->subtotal)
        ->and(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->exists())->toBeTrue();

    Log::shouldHaveReceived('notice')->with('Super admin placed a manual order.', [
        'admin_id' => $this->super->id,
        'order' => $order->id,
        'amount' => $order->subtotal,
        'method' => 'nequi',
    ]);
});

test('the buyer gets the email with their photos', function () {
    Notification::fake();
    $this->actingAs($this->super);
    $this->post(route('events.checkout.manual', $this->event), manualForm(manualSummary($this->event, $this->photo)));

    Notification::assertSentTo(User::query()->where('email', 'ana@example.com')->sole(), PurchaseReady::class);
});

test('the amount received must be the order total, and the buyer must have accepted the terms', function () {
    $this->actingAs($this->super);
    $summary = manualSummary($this->event, $this->photo);

    $this->post(route('events.checkout.manual', $this->event), manualForm($summary, ['amount' => manualForm($summary)['amount'] - 1]))
        ->assertSessionHasErrors(['amount' => __('The amount received must be the order total.')]);

    $this->post(route('events.checkout.manual', $this->event), manualForm($summary, ['terms' => '0']))
        ->assertSessionHasErrors(['terms' => __('Confirm that the buyer accepted the terms.')]);

    expect(Order::query()->count())->toBe(0)
        ->and(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();
});

test('only the super admin sees and registers manual orders', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);
    $this->actingAs($admin);
    $summary = manualSummary($this->event, $this->photo)
        ->assertInertia(fn (Assert $page) => $page->where('auth.isSuperAdmin', false));

    $this->post(route('events.checkout.manual', $this->event), manualForm($summary))->assertForbidden();

    auth()->logout();
    $this->post(route('events.checkout.manual', $this->event), manualForm($summary))->assertRedirect(route('login'));

    expect(Order::query()->count())->toBe(0);
});
