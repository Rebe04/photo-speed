<?php

use App\Actions\Sales\RecordSale;
use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Photo;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Notifications\SharedDiscountRaised;
use App\Support\Media;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * El compartido del evento máximo (§3.5, tarea 1.27b): el organizador lo
 * fija en las reglas; el fotógrafo lo acepta al inscribirse, y si se activa
 * o se sube, los inscritos deben aceptarlo de nuevo para seguir subiendo
 * fotos. El fotógrafo ve en su panel cuánto le costó cada cupón.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-07 10:00'));
    $this->organizer = User::factory()->create()->assignRole([Role::Athlete, Role::Organizer]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->published([
        'platform_fee_bps' => 1200,
        'organizer_fee_bps' => 800,
    ])->create(['event_date' => '2026-11-15', 'start_time' => '06:00:00']);
});

function sharedDiscountPhotographer(): User
{
    return PhotographerProfile::factory()->verified()->create()->user->assignRole([Role::Athlete, Role::Photographer]);
}

/**
 * Las reglas del evento tal como las manda el formulario, con ese máximo.
 *
 * @return array<string, mixed>
 */
function sharedDiscountRules(Event $event, ?string $max): array
{
    $rules = $event->rules;

    return [
        'photo_price' => (string) $rules->photo_price,
        'package_price' => (string) $rules->package_price,
        'organizer_fee_bps' => (string) $rules->organizer_fee_bps,
        'max_shared_discount_bps' => $max ?? '',
        'enrollment_mode' => $rules->enrollment_mode->value,
        'upload_deadline' => '2026-11-18',
    ];
}

test('the organizer sets the maximum shared discount, never into the part of the platform', function () {
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), sharedDiscountRules($this->event, '2000'))
        ->assertSessionHasNoErrors();

    expect($this->event->rules->refresh()->max_shared_discount_bps)->toBe(2000);

    // Con la plataforma en 12 %, llega hasta el 88 %.
    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), sharedDiscountRules($this->event, '8900'))
        ->assertSessionHasErrors(['max_shared_discount_bps' => 'El descuento compartido puede llegar hasta 88%.']);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), sharedDiscountRules($this->event, null))
        ->assertSessionHasNoErrors();

    expect($this->event->rules->refresh()->max_shared_discount_bps)->toBeNull();
});

test('raising the maximum asks the enrolled photographers who accepted less, not the organizer', function () {
    $this->event->rules->forceFill(['max_shared_discount_bps' => 1000])->save();
    $accepted = EventPhotographer::factory()->for($this->event)->create(['shared_discount_bps' => 1000]);
    $pending = EventPhotographer::factory()->pending()->for($this->event)->create(['shared_discount_bps' => 1000]);
    $rejected = EventPhotographer::factory()->rejected()->for($this->event)->create();
    $own = EventPhotographer::factory()->for($this->event)->by($this->organizer)->create(['shared_discount_bps' => 1000]);

    $this->actingAs($this->organizer)
        ->put(route('organizer.events.rules.update', $this->event), sharedDiscountRules($this->event, '1500'))
        ->assertSessionHasNoErrors();

    Notification::assertSentTo([$accepted->photographer, $pending->photographer], SharedDiscountRaised::class);
    Notification::assertNotSentTo([$rejected->photographer, $this->organizer], SharedDiscountRaised::class);

    // Él lo fijó: queda aceptado. Los demás no suben hasta aceptarlo.
    expect($own->refresh()->shared_discount_bps)->toBe(1500)
        ->and($accepted->refresh()->setRelation('event', $this->event->refresh())->needsSharedDiscountAcceptance())->toBeTrue();
});

test('lowering the maximum or saving it again asks nobody', function () {
    $this->event->rules->forceFill(['max_shared_discount_bps' => 1500])->save();
    $enrollment = EventPhotographer::factory()->for($this->event)->create(['shared_discount_bps' => 1500]);

    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), sharedDiscountRules($this->event, '1500'));
    $this->actingAs($this->organizer)->put(route('organizer.events.rules.update', $this->event), sharedDiscountRules($this->event, '1000'));

    Notification::assertNothingSent();

    expect($enrollment->refresh()->setRelation('event', $this->event->refresh())->needsSharedDiscountAcceptance())->toBeFalse();
});

test('the photographer accepts the shared discount to enroll, and it is stored', function () {
    $this->event->rules->forceFill(['max_shared_discount_bps' => 1500])->save();
    $photographer = sharedDiscountPhotographer();

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $this->event))
        ->assertSessionHasErrors(['accept_shared_discount' => 'Acepta el descuento compartido del evento para inscribirte.']);

    $this->actingAs($photographer)
        ->post(route('photographer.events.enrollment.store', $this->event), ['accept_shared_discount' => true])
        ->assertSessionHasNoErrors();

    $enrollment = $this->event->enrollments()->sole();

    expect($enrollment->status)->toBe(EnrollmentStatus::Approved)
        ->and($enrollment->shared_discount_bps)->toBe(1500)
        ->and($enrollment->shared_discount_accepted_at)->not->toBeNull();
});

test('without a shared discount there is nothing to accept', function () {
    $this->actingAs(sharedDiscountPhotographer())
        ->post(route('photographer.events.enrollment.store', $this->event))
        ->assertSessionHasNoErrors();

    expect($this->event->enrollments()->sole()->shared_discount_bps)->toBeNull();
});

test('a photographer who has not accepted the current maximum cannot upload until he accepts it', function () {
    Storage::fake(Media::diskName());
    Queue::fake();
    $this->event->rules->forceFill(['max_shared_discount_bps' => 1500])->save();
    $enrollment = EventPhotographer::factory()->for($this->event)->create(['shared_discount_bps' => 1000]);
    $this->travelTo(CarbonImmutable::parse('2026-11-15 10:00'));
    $files = ['files' => [['name' => 'IMG_1.jpg', 'content_type' => 'image/jpeg', 'size' => 12_000_000]]];

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.photos.create', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('window.isOpen', false)
            ->where('window.needsSharedDiscount', true)
            ->where('window.closedReason', 'Acepta el descuento compartido del evento para subir fotos.'));

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), $files)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['files' => 'Acepta el descuento compartido del evento para subir fotos.']);

    $this->actingAs($enrollment->photographer)
        ->get(route('photographer.events.show', $this->event))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rules.maxSharedDiscountBps', 1500)
            ->where('enrollment.sharedDiscountBps', 1000)
            ->where('enrollment.needsSharedDiscount', true));

    $this->actingAs($enrollment->photographer)
        ->post(route('photographer.events.shared-discount.store', $this->event))
        ->assertRedirect(route('photographer.events.show', $this->event));

    expect($enrollment->refresh()->shared_discount_bps)->toBe(1500);

    $this->actingAs($enrollment->photographer)
        ->postJson(route('photographer.events.photos.upload-urls', $this->event), $files)
        ->assertOk();
});

test('only an enrolled photographer accepts it, and only when there is one', function () {
    $this->actingAs(sharedDiscountPhotographer())
        ->post(route('photographer.events.shared-discount.store', $this->event))
        ->assertNotFound();

    $enrollment = EventPhotographer::factory()->for($this->event)->create();

    $this->actingAs($enrollment->photographer)
        ->post(route('photographer.events.shared-discount.store', $this->event))
        ->assertSessionHasErrors(['shared_discount' => 'Este evento no tiene descuento compartido.']);
});

test('the dashboard of the photographer shows the coupon of each sale and what it cost him', function () {
    $this->event->rules->forceFill(['photo_price' => 15000, 'max_shared_discount_bps' => 2000])->save();
    $enrollment = EventPhotographer::factory()->for($this->event)->create(['photos_count' => 1, 'shared_discount_bps' => 2000]);
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $coupon = Coupon::factory()->eventShared(500)->for($this->event)->create(['code' => 'JUNTOS5']);
    $order = Order::factory()->for($this->event)->paid()->create(['coupon_id' => $coupon->id, 'subtotal' => 14250, 'discount' => 750]);
    $order->items()->create(['type' => 'photo', 'photo_id' => $photo->id, 'price' => 15000, 'discount' => 750]);
    app(RecordSale::class)->handle($order);

    $this->actingAs($enrollment->photographer)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sales.0.net', 10294)
            ->where('sales.0.coupon', ['code' => 'JUNTOS5', 'cost' => 661]));
});
