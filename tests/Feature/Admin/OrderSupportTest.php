<?php

use App\Actions\Sales\RecordSale;
use App\Enums\OrderItemType;
use App\Enums\Role;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\PurchaseReady;
use App\Support\PhotoAccess;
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

/*
 * Pasar la compra a la cuenta que ya existe (1.45): el correo mal escrito
 * creó una cuenta nueva y el correcto ya tenía la suya.
 */

/** Una orden pagada de una foto, con su derecho de descarga creado por la cola. */
function moveOrderWithPhoto(User $buyer): Order
{
    $event = Event::factory()->published()->create();
    $photo = Photo::factory()->uploadedBy(EventPhotographer::factory()->for($event)->create())->ready()->create();
    $order = Order::factory()->for($event)->for($buyer, 'buyer')->paid()->create([
        'buyer_email' => $buyer->email,
        'subtotal' => $event->rules->photo_price,
    ]);
    $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => $event->rules->photo_price]);
    app(RecordSale::class)->handle($order);

    return $order;
}

test('the super admin moves the purchase to the account that already has the right email', function () {
    $ghost = User::factory()->unverified()->create(['email' => 'dres_92@example.col']);
    $real = User::factory()->create(['name' => 'Andrés', 'email' => 'dres_92@example.com']);
    $order = moveOrderWithPhoto($ghost);
    $other = moveOrderWithPhoto($ghost);
    $photoId = $order->items()->value('photo_id');
    Notification::fake();

    // Corregir el correo no sirve: ya es de otra cuenta, y el diálogo ofrece pasarle la compra.
    $this->actingAs($this->super)
        ->post(route('admin.orders.buyer-email', $order), ['email' => 'Dres_92@Example.com'])
        ->assertSessionHasErrors(['email' => 'Ese correo ya es de otra cuenta.', 'existingAccount' => 'Andrés']);

    $this->post(route('admin.orders.move-to-account', $order), ['email' => ' Dres_92@Example.com '])
        ->assertRedirect(route('admin.orders.show', $order))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pasamos la compra a la cuenta de dres_92@example.com y le enviamos el correo de compra.']);

    expect($order->fresh()->buyer_id)->toBe($real->id)
        // El correo con que se compró se conserva, y la cuenta de antes queda como estaba.
        ->and($order->fresh()->buyer_email)->toBe('dres_92@example.col')
        ->and(Entitlement::query()->whereIn('order_item_id', $order->items()->select('id'))->pluck('buyer_id')->all())->toBe([$real->id])
        ->and(PhotoAccess::forBuyer($real)->pluck('photos.id')->all())->toBe([$photoId])
        ->and(PhotoAccess::forBuyer($ghost)->pluck('photos.id')->all())->not->toContain($photoId)
        ->and($ghost->fresh()->email)->toBe('dres_92@example.col')
        // Solo esta orden: las otras de la cuenta mal escrita se pasan una por una.
        ->and($other->fresh()->buyer_id)->toBe($ghost->id);

    Notification::assertSentTo($real, PurchaseReady::class, fn (PurchaseReady $notification): bool => $notification->order->is($order));
    Notification::assertNotSentTo($ghost, PurchaseReady::class);

    $this->get(route('admin.orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page
            ->where('buyer.email', 'dres_92@example.com')
            ->where('buyer.orderEmail', 'dres_92@example.col'));
});

test('only the super admin moves a paid purchase, and only from an account that never verified its email', function () {
    User::factory()->create(['email' => 'real@example.com']);
    $verified = User::factory()->create();
    $verifiedOrder = Order::factory()->for($verified, 'buyer')->paid()->create();
    $pending = Order::factory()->for($this->buyer, 'buyer')->create();

    $this->actingAs($this->admin)->post(route('admin.orders.move-to-account', $this->order), ['email' => 'real@example.com'])->assertForbidden();
    $this->actingAs($this->super)->post(route('admin.orders.move-to-account', $verifiedOrder), ['email' => 'real@example.com'])->assertForbidden();
    $this->actingAs($this->super)->post(route('admin.orders.move-to-account', $pending), ['email' => 'real@example.com'])->assertForbidden();

    expect($this->order->fresh()->buyer_id)->toBe($this->buyer->id)
        ->and($verifiedOrder->fresh()->buyer_id)->toBe($verified->id)
        ->and($pending->fresh()->buyer_id)->toBe($this->buyer->id);

    Notification::assertNothingSent();
});

test('the purchase only moves to another enabled account', function (string $email, string $message) {
    User::factory()->create(['email' => 'disabled@example.com', 'disabled_at' => now()]);

    $this->actingAs($this->super)
        ->post(route('admin.orders.move-to-account', $this->order), ['email' => $email])
        ->assertSessionHasErrors(['email' => $message]);

    expect($this->order->fresh()->buyer_id)->toBe($this->buyer->id);

    Notification::assertNothingSent();
})->with([
    'no account' => ['nadie@example.com', 'Ese correo no es de otra cuenta.'],
    'the same account' => ['luisa1999920@example.com', 'Ese correo no es de otra cuenta.'],
    'a disabled account' => ['disabled@example.com', 'Esa cuenta está deshabilitada: no puede recibir la compra.'],
]);

test('correcting the email does not offer a disabled account', function () {
    User::factory()->create(['email' => 'disabled@example.com', 'disabled_at' => now()]);

    $this->actingAs($this->super)
        ->post(route('admin.orders.buyer-email', $this->order), ['email' => 'disabled@example.com'])
        ->assertSessionHasErrors(['email' => 'Ese correo ya es de otra cuenta.'])
        ->assertSessionDoesntHaveErrors('existingAccount');
});
