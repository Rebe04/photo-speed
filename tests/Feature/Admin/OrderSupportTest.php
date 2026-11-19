<?php

use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use App\Notifications\PurchaseReady;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Soporte de una orden pagada desde Ventas (tarea 1.26): cualquier admin
 * reenvía el correo de compra; solo el superadmin corrige un correo mal
 * escrito, y solo si la cuenta nunca lo verificó.
 */

beforeEach(function () {
    Notification::fake();
    config(['photospeed.super_admins' => ['boss@example.com']]);

    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole([Role::Athlete, Role::Admin]);
    $this->admin = User::factory()->create()->assignRole([Role::Athlete, Role::Admin]);
    $this->buyer = User::factory()->unverified()->create(['email' => 'luisa1999920@example.com']);
    $this->order = Order::factory()->for($this->buyer, 'buyer')->paid()->create(['buyer_email' => 'luisa1999920@example.com']);
});

test('any admin resends the purchase email of a paid order, once a minute', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.orders.purchase-email', $this->order))
        ->assertRedirect(route('admin.orders.show', $this->order))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Le enviamos otra vez el correo de compra a luisa1999920@example.com.']);

    Notification::assertSentToTimes($this->buyer, PurchaseReady::class, 1);
    Notification::assertSentTo($this->buyer, PurchaseReady::class, fn (PurchaseReady $notification): bool => $notification->order->is($this->order));

    $this->post(route('admin.orders.purchase-email', $this->order))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'El correo de compra se envió hace un momento. Espera un minuto para enviarlo otra vez.']);

    Notification::assertSentToTimes($this->buyer, PurchaseReady::class, 1);

    $this->travel(61)->seconds();
    $this->post(route('admin.orders.purchase-email', $this->order));

    Notification::assertSentToTimes($this->buyer, PurchaseReady::class, 2);
});

test('the purchase email is resent only by an admin and only for a paid order', function () {
    $athlete = User::factory()->create()->assignRole(Role::Athlete);
    $pending = Order::factory()->for($this->buyer, 'buyer')->create();

    $this->actingAs($athlete)->post(route('admin.orders.purchase-email', $this->order))->assertForbidden();
    $this->actingAs($this->admin)->post(route('admin.orders.purchase-email', $pending))->assertForbidden();

    Notification::assertNothingSent();
});

test('the super admin corrects a mistyped email and the purchase email goes to the new one', function () {
    $this->actingAs($this->super)
        ->post(route('admin.orders.buyer-email', $this->order), ['email' => ' Luisa199920@Example.com '])
        ->assertRedirect(route('admin.orders.show', $this->order))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Corregimos el correo y le enviamos el correo de compra a luisa199920@example.com.']);

    $buyer = $this->buyer->fresh();

    expect($buyer->email)->toBe('luisa199920@example.com')
        ->and($buyer->hasVerifiedEmail())->toBeFalse()
        // La orden conserva el correo con que se compró.
        ->and($this->order->fresh()->buyer_email)->toBe('luisa1999920@example.com');

    Notification::assertSentTo($buyer, PurchaseReady::class, fn (PurchaseReady $notification, array $channels, User $notifiable): bool => $notifiable->email === 'luisa199920@example.com');

    $this->get(route('admin.orders.show', $this->order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('buyer.email', 'luisa199920@example.com')
            ->where('buyer.orderEmail', 'luisa1999920@example.com'));
});

test('only the super admin corrects an email, never a verified one and only on a paid order', function () {
    $verified = User::factory()->create();
    $verifiedOrder = Order::factory()->for($verified, 'buyer')->paid()->create();
    $pending = Order::factory()->for($this->buyer, 'buyer')->create();

    $this->actingAs($this->admin)->post(route('admin.orders.buyer-email', $this->order), ['email' => 'otro@example.com'])->assertForbidden();
    $this->actingAs($this->super)->post(route('admin.orders.buyer-email', $verifiedOrder), ['email' => 'otro@example.com'])->assertForbidden();
    $this->actingAs($this->super)->post(route('admin.orders.buyer-email', $pending), ['email' => 'otro@example.com'])->assertForbidden();

    expect($this->buyer->fresh()->email)->toBe('luisa1999920@example.com')
        ->and($verified->fresh()->email)->toBe($verified->email);

    Notification::assertNothingSent();
});

test('the new email must be valid and not belong to another account', function (string $email, string $message) {
    User::factory()->create(['email' => 'Taken@Example.com']);

    $this->actingAs($this->super)
        ->post(route('admin.orders.buyer-email', $this->order), ['email' => $email])
        ->assertSessionHasErrors(['email' => $message]);

    expect($this->buyer->fresh()->email)->toBe('luisa1999920@example.com');

    Notification::assertNothingSent();
})->with([
    'another account' => ['taken@example.com', 'Ese correo ya es de otra cuenta.'],
    'not an email' => ['luisa199920', 'El campo correo electrónico debe ser una dirección de correo válida.'],
]);

test('the order detail tells each admin the support they can give', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.orders.show', $this->order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('buyer.emailVerified', false)
            ->where('support.canResendPurchase', true)
            ->where('support.canChangeEmail', false));

    $this->actingAs($this->super)
        ->get(route('admin.orders.show', $this->order))
        ->assertInertia(fn (Assert $page) => $page->where('support.canChangeEmail', true));

    $this->buyer->markEmailAsVerified();

    $this->get(route('admin.orders.show', $this->order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('buyer.emailVerified', true)
            ->where('support.canChangeEmail', false));
});
