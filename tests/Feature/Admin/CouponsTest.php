<?php

use App\Enums\CouponDiscountType;
use App\Enums\CouponFunding;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Notifications\CouponGift;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Admin → Cupones (§3.5, tarea 1.27): solo el superadmin los crea, ve sus
 * usos y su costo, y los desactiva.
 */

beforeEach(function () {
    config(['photospeed.super_admins' => ['boss@example.com']]);
    $this->super = User::factory()->create(['email' => 'boss@example.com'])->assignRole(Role::Admin);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function couponForm(array $overrides = []): array
{
    return [
        'code' => '',
        'funding' => 'platform',
        'discount_type' => 'percent',
        'percent' => '10',
        'event_id' => '',
        'starts_at' => '',
        'ends_at' => '',
        'max_uses' => '',
        'max_uses_per_buyer' => '1',
        'email' => '',
        'campaign' => '',
        ...$overrides,
    ];
}

test('only the super admin sees and creates coupons', function () {
    $admin = User::factory()->create()->assignRole(Role::Admin);

    $this->actingAs($admin)->get(route('admin.coupons.index'))->assertForbidden();
    $this->actingAs($admin)->post(route('admin.coupons.store'), couponForm())->assertForbidden();
    $this->actingAs($admin)->patch(route('admin.coupons.update', Coupon::factory()->create()), ['active' => '0'])->assertForbidden();

    $this->actingAs($this->super)->get(route('admin.coupons.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/coupons'));
});

test('the super admin creates a shared coupon for an event, with its rules', function () {
    $event = Event::factory()->published()->create();

    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm([
        'code' => ' verano 5 ',
        'funding' => 'shared',
        'percent' => '12,5',
        'event_id' => (string) $event->id,
        'starts_at' => '2026-12-01T08:00',
        'ends_at' => '2026-12-31T23:59',
        'max_uses' => '50',
        'max_uses_per_buyer' => '2',
        'email' => ' Ana@Example.com ',
        'campaign' => ' Patrocinador   X ',
    ]))->assertRedirect(route('admin.coupons.index'))->assertSessionHasNoErrors();

    $coupon = Coupon::query()->sole();

    expect($coupon->only(['code', 'funding', 'discount_type', 'percent_bps', 'amount', 'event_id', 'max_uses', 'max_uses_per_buyer', 'email', 'campaign', 'created_by']))->toBe([
        'code' => 'VERANO5',
        'funding' => CouponFunding::Shared,
        'discount_type' => CouponDiscountType::Percent,
        'percent_bps' => 1250,
        'amount' => null,
        'event_id' => $event->id,
        'max_uses' => 50,
        'max_uses_per_buyer' => 2,
        'email' => 'ana@example.com',
        'campaign' => 'Patrocinador X',
        'created_by' => $this->super->id,
    ])->and($coupon->starts_at->equalTo(CarbonImmutable::parse('2026-12-01 08:00', 'America/Bogota')))->toBeTrue()
        ->and($coupon->ends_at->equalTo(CarbonImmutable::parse('2026-12-31 23:59', 'America/Bogota')))->toBeTrue();
});

test('without a code one easy to dictate is generated', function () {
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm())->assertSessionHasNoErrors();

    expect(Coupon::query()->sole()->code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{8}$/');
});

test('a fixed amount coupon keeps the amount in pesos', function () {
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm([
        'discount_type' => 'fixed',
        'percent' => '',
        'amount' => '10000',
    ]))->assertSessionHasNoErrors();

    expect(Coupon::query()->sole()->only(['discount_type', 'percent_bps', 'amount']))->toBe([
        'discount_type' => CouponDiscountType::Fixed,
        'percent_bps' => null,
        'amount' => 10000,
    ]);
});

test('only a platform coupon can be free; the shared one goes up to 99 percent', function () {
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['funding' => 'shared', 'percent' => '100']))
        ->assertSessionHasErrors(['percent' => 'Un cupón compartido llega hasta el 99 %. Solo los de la plataforma pueden ser gratis.']);
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['funding' => 'shared', 'percent' => '99']))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['percent' => '100']))
        ->assertSessionHasNoErrors();

    expect(Coupon::query()->pluck('percent_bps')->sort()->values()->all())->toBe([9900, 10000]);
});

test('the coupon form is validated', function (array $overrides, string $field) {
    Coupon::factory()->create(['code' => 'REPETIDO']);

    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'repeated code' => [['code' => 'repetido'], 'code'],
    'code with symbols' => [['code' => 'HOLA!'], 'code'],
    'no percent' => [['percent' => ''], 'percent'],
    'zero percent' => [['percent' => '0'], 'percent'],
    'no amount' => [['discount_type' => 'fixed', 'percent' => ''], 'amount'],
    'ended' => [['ends_at' => '2020-01-01T00:00'], 'ends_at'],
    'ends before it starts' => [['starts_at' => '2027-02-01T00:00', 'ends_at' => '2027-01-01T00:00'], 'ends_at'],
    'no uses per account' => [['max_uses_per_buyer' => '0'], 'max_uses_per_buyer'],
    'bad email' => [['email' => 'ana'], 'email'],
    'unknown funding' => [['funding' => 'organizer'], 'funding'],
]);

test('the list shows the uses, the reserved ones and the cost of each coupon and campaign', function () {
    $event = Event::factory()->published()->create();
    $coupon = Coupon::factory()->create(['code' => 'SPONSOR', 'campaign' => 'Patrocinador X', 'max_uses' => 10]);
    Coupon::factory()->create(['code' => 'SPONSOR2', 'campaign' => 'Patrocinador X']);
    Order::factory()->for($event)->paid()->create(['coupon_id' => $coupon->id, 'discount' => 4500]);
    Order::factory()->for($event)->paid()->create(['coupon_id' => $coupon->id, 'discount' => 1200]);
    Order::factory()->for($event)->create(['coupon_id' => $coupon->id, 'discount' => 900]);
    Order::factory()->for($event)->create(['coupon_id' => $coupon->id, 'discount' => 900, 'status' => OrderStatus::Expired]);

    $this->actingAs($this->super)->get(route('admin.coupons.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('coupons.1.code', 'SPONSOR')
            ->where('coupons.1.uses', 2)
            ->where('coupons.1.reserved', 1)
            ->where('coupons.1.cost', 5700)
            ->where('coupons.1.maxUses', 10)
            ->where('coupons.1.value', '10 %')
            ->where('campaigns', [['name' => 'Patrocinador X', 'coupons' => 2, 'uses' => 2, 'cost' => 5700]])
            ->where('events.0.id', $event->id));
});

test('the super admin disables and enables a coupon', function () {
    $coupon = Coupon::factory()->create();

    $this->actingAs($this->super)->patch(route('admin.coupons.update', $coupon), ['active' => '0'])
        ->assertRedirect(route('admin.coupons.index'));
    expect($coupon->refresh()->isDisabled())->toBeTrue();

    $this->actingAs($this->super)->patch(route('admin.coupons.update', $coupon), ['active' => '1']);
    expect($coupon->refresh()->isDisabled())->toBeFalse();
});

/**
 * El texto del correo del cupón, línea por línea.
 */
function couponMailText(Coupon $coupon): string
{
    $mail = (new CouponGift($coupon->refresh()))->toMail(new AnonymousNotifiable);

    return implode("\n", [$mail->subject, ...$mail->introLines, $mail->actionText, $mail->actionUrl, ...$mail->outroLines]);
}

test('a personal coupon is sent to its email with its message and the instructions from its rules', function () {
    Notification::fake();
    $event = Event::factory()->published()->create(['name' => 'Media Maratón del Meta']);

    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm([
        'code' => 'PERDON15',
        'percent' => '15',
        'event_id' => (string) $event->id,
        'ends_at' => '2027-01-18T23:59',
        'email' => 'Ana@Example.com',
        'message' => "Supimos que tuviste inconvenientes con tu compra.\r\n\r\nTe regalamos {descuento} de descuento sobre el total de tu próxima compra.",
        'send' => '1',
    ]))->assertSessionHasNoErrors();

    $coupon = Coupon::query()->sole();

    // El marcador se guarda tal cual: el valor se pone al enviar.
    expect($coupon->message)->toBe("Supimos que tuviste inconvenientes con tu compra.\n\nTe regalamos {descuento} de descuento sobre el total de tu próxima compra.")
        ->and($coupon->sent_at)->not->toBeNull();

    Notification::assertSentOnDemand(CouponGift::class, fn (CouponGift $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ana@example.com' && $notification->coupon->is($coupon));

    $text = couponMailText($coupon);

    expect($text)
        ->toContain('Un cupón para tu próxima compra en PhotoSpeed')
        ->toContain("Supimos que tuviste inconvenientes con tu compra.\nTe regalamos 15 % de descuento sobre el total de tu próxima compra.")
        ->toContain('Tu código es **PERDON15**: 15 % de descuento sobre el total de tu carrito.')
        ->toContain('- Sirve en Media Maratón del Meta.')
        ->toContain('- Vence el 18 de enero de 2027, 11:59 p. m. (hora de Colombia).')
        ->toContain('- Lo puedes usar una vez.')
        ->toContain('- Solo sirve si compras con este correo.')
        ->toContain('- Al pagar, escríbelo en «¿Tienes un código?».')
        ->toContain('Buscar mis fotos')
        ->toContain(route('events.show', $event))
        ->not->toContain('{descuento}');
});

test('without a message the email carries only the coupon and its instructions', function () {
    $coupon = Coupon::factory()->fixed(10000)->create(['code' => 'SOLO', 'email' => 'ana@example.com', 'max_uses_per_buyer' => 2]);

    $text = couponMailText($coupon);

    expect(explode("\n", $text)[1])->toBe('Tu código es **SOLO**: $10.000 de descuento sobre el total de tu carrito.')
        ->and($text)->toContain('- Sirve en cualquier evento.')
        ->toContain('- Lo puedes usar 2 veces.')
        ->toContain(route('home'))
        ->not->toContain('Vence el');
});

test('a coupon is not sent unless asked, and sending it needs the email', function () {
    Notification::fake();

    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['email' => 'ana@example.com', 'message' => 'Hola']))
        ->assertSessionHasNoErrors();
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['send' => '1']))
        ->assertSessionHasErrors(['email' => 'Para enviarlo, escribe el correo.']);

    Notification::assertNothingSent();
    expect(Coupon::query()->sole()->only(['message', 'sent_at']))->toBe(['message' => 'Hola', 'sent_at' => null]);
});

test('a public coupon keeps no message and the message has a limit', function () {
    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['message' => 'Hola']))
        ->assertSessionHasNoErrors();

    expect(Coupon::query()->sole()->message)->toBeNull();

    $this->actingAs($this->super)->post(route('admin.coupons.store'), couponForm(['email' => 'ana@example.com', 'message' => str_repeat('a', 1001)]))
        ->assertSessionHasErrors('message');
});

test('the super admin sends a personal coupon again', function () {
    Notification::fake();
    $coupon = Coupon::factory()->create(['email' => 'ana@example.com', 'sent_at' => now()->subDay()]);

    $this->actingAs($this->super)->post(route('admin.coupons.send', $coupon))
        ->assertRedirect(route('admin.coupons.index'));

    Notification::assertSentOnDemandTimes(CouponGift::class, 1);
    expect($coupon->refresh()->sent_at->isToday())->toBeTrue();

    // La lista muestra el mensaje con el descuento y el último envío.
    $coupon->forceFill(['message' => 'Te regalamos {descuento}.'])->save();
    $this->actingAs($this->super)->get(route('admin.coupons.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('coupons.0.message', 'Te regalamos 10 %.')
            ->where('coupons.0.sentAt', $coupon->sent_at->toIso8601String()));
});

test('only a personal coupon is sent, and only by the super admin', function () {
    Notification::fake();
    $public = Coupon::factory()->create();
    $personal = Coupon::factory()->create(['email' => 'ana@example.com']);

    $this->actingAs($this->super)->post(route('admin.coupons.send', $public))
        ->assertSessionHasErrors(['coupon' => 'Solo se puede enviar un cupón personal, con correo.']);
    $this->actingAs(User::factory()->create()->assignRole(Role::Admin))->post(route('admin.coupons.send', $personal))
        ->assertForbidden();

    Notification::assertNothingSent();
});

test('a disabled or expired coupon is not sent', function (Closure $attributes) {
    Notification::fake();
    $coupon = Coupon::factory()->create(['email' => 'ana@example.com', ...$attributes()]);

    $this->actingAs($this->super)->post(route('admin.coupons.send', $coupon))
        ->assertSessionHasErrors(['coupon' => 'Ese cupón está inactivo o vencido: no se puede enviar.']);

    Notification::assertNothingSent();
})->with([
    'disabled' => [fn (): array => ['disabled_at' => now()]],
    'expired' => [fn (): array => ['ends_at' => now()->subMinute()]],
]);

test('the email turns no text into a link or an image', function () {
    $event = Event::factory()->published()->create(['name' => 'Carrera [gana](https://example.org)']);
    $coupon = Coupon::factory()->create([
        'email' => 'ana@example.com',
        'event_id' => $event->id,
        'message' => 'Mira ![foto](https://example.org/x.png) y [aquí](https://example.org).',
    ]);

    $text = couponMailText($coupon);

    expect($text)->toContain('Mira !\[foto\](https://example.org/x.png) y \[aquí\](https://example.org).')
        ->toContain('Sirve en Carrera \[gana\](https://example.org).');
});

test('the value of a coupon reads like the admin wrote it', function () {
    expect(Coupon::factory()->percent(500)->make()->valueLabel())->toBe('5 %')
        ->and(Coupon::factory()->percent(1250)->make()->valueLabel())->toBe('12,5 %')
        ->and(Coupon::factory()->free()->make()->valueLabel())->toBe('Gratis')
        ->and(Coupon::factory()->fixed(10000)->make()->valueLabel())->toBe('$10.000');
});
