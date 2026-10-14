<?php

use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\OrderItemType;
use App\Enums\PhotoStatus;
use App\Enums\Role;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\User;
use App\Support\Media;
use App\Support\PackagePhotos;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Fotos ocultas por un reclamo (§6, «Páginas legales», tarea 1.19b): el
 * admin busca la foto por su número, la oculta con un motivo y la vuelve a
 * mostrar. Deja de verse y de venderse; quien la compró antes la conserva.
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake(Media::diskName());
    Storage::disk(Media::diskName())->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiresAt, array $options): string => "https://media.test/{$path}",
    );

    $this->admin = User::factory()->create(['name' => 'Ana Admin'])->assignRole([Role::Athlete, Role::Admin]);
    $this->event = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create();
    $this->enrollment = EventPhotographer::factory()->for($this->event)->create();
});

/** Una foto lista del evento, con ese dorsal confirmado. */
function moderatedPhoto(EventPhotographer $enrollment, string $bib = '612'): Photo
{
    $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
    BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

    return $photo;
}

/**
 * Una orden pagada del comprador, registrada como en la cola: una foto
 * suelta o el paquete de un dorsal.
 */
function moderatedOrder(User $buyer, Event $event, Photo|string $item): Order
{
    $order = Order::factory()->for($event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);
    $order->items()->create($item instanceof Photo
        ? ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => 12000]
        : ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => 45000]);
    app(RecordSale::class)->handle($order);

    return $order;
}

function hidePhoto(User $admin, Photo $photo, string $reason = 'La corredora pidió que no se venda.'): void
{
    test()->actingAs($admin)
        ->from(route('admin.photos.hidden.index'))
        ->post(route('admin.photos.hide', $photo), ['reason' => $reason])
        ->assertRedirect(route('admin.photos.hidden.index'))
        ->assertSessionHasNoErrors();
}

test('only the admin sees the hidden photos', function (?Role $role, int $status) {
    $user = $role === null ? null : User::factory()->create()->assignRole($role);

    $response = $user === null
        ? $this->get(route('admin.photos.hidden.index'))
        : $this->actingAs($user)->get(route('admin.photos.hidden.index'));

    $status === 302 ? $response->assertRedirect(route('login')) : $response->assertStatus($status);
})->with([
    'guest' => [null, 302],
    'athlete' => [Role::Athlete, 403],
    'photographer' => [Role::Photographer, 403],
    'organizer' => [Role::Organizer, 403],
    'admin' => [Role::Admin, 200],
]);

test('the admin finds a photo by the number the buyer sees', function () {
    $photo = moderatedPhoto($this->enrollment);
    $photo->photographer->photographerProfile->update(['display_name' => 'Foto Laura']);

    $this->actingAs($this->admin)
        ->get(route('admin.photos.hidden.index', ['foto' => " {$photo->id} "]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/photos/hidden')
            ->where('search', $photo->id)
            ->where('photo.id', $photo->id)
            ->where('photo.status', 'ready')
            ->where('photo.event.name', $this->event->name)
            ->where('photo.event.slug', $this->event->slug)
            ->where('photo.photographer', 'Foto Laura')
            ->where('photo.name', $photo->original_name)
            ->where('photo.thumb.src', Media::disk()->url($photo->thumb_path))
            ->where('photo.hiddenAt', null));
});

test('a search that is not a photo number finds nothing', function (string $search, ?int $number) {
    moderatedPhoto($this->enrollment);

    $this->actingAs($this->admin)
        ->get(route('admin.photos.hidden.index', ['foto' => $search]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('search', $number)->where('photo', null));
})->with([
    'letters' => ['foto uno', null],
    'empty' => ['', null],
    'no photo with that number' => ['999999', 999999],
]);

test('a photo still in the pipeline shows without a thumbnail', function () {
    $photo = Photo::factory()->uploadedBy($this->enrollment)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.photos.hidden.index', ['foto' => $photo->id]))
        ->assertInertia(fn (Assert $page) => $page->where('photo.status', 'uploaded')->where('photo.thumb', null));
});

test('the admin hides a photo with the reason, and it stops showing and selling', function () {
    $photo = moderatedPhoto($this->enrollment);
    $this->freezeSecond();

    hidePhoto($this->admin, $photo, '  La corredora pidió por correo que no se venda.  ');

    $photo->refresh();
    expect($photo->status)->toBe(PhotoStatus::Hidden)
        ->and($photo->hidden_at->equalTo(now()))->toBeTrue()
        ->and($photo->hidden_by)->toBe($this->admin->id)
        ->and($photo->hidden_reason)->toBe('La corredora pidió por correo que no se venda.')
        // Lo que se vende y se busca pide fotos listas.
        ->and(PackagePhotos::query($this->event->id, '612', null)->exists())->toBeFalse();

    $this->get(route('events.results', [$this->event, 'dorsal' => '612']))
        ->assertInertia(fn (Assert $page) => $page->where('photos', []));
});

test('the toast names the hidden photo', function () {
    $photo = moderatedPhoto($this->enrollment);

    $this->actingAs($this->admin)
        ->post(route('admin.photos.hide', $photo), ['reason' => 'Reclamo del autor.'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => "Ocultamos la foto N.º {$photo->id}."]);
});

test('hiding a photo needs a reason', function (string $reason, string $error) {
    $photo = moderatedPhoto($this->enrollment);

    $this->actingAs($this->admin)
        ->post(route('admin.photos.hide', $photo), ['reason' => $reason])
        ->assertSessionHasErrors(['reason' => $error]);

    expect($photo->refresh()->status)->toBe(PhotoStatus::Ready);
})->with([
    'missing' => ['', 'El campo motivo es obligatorio.'],
    'too long' => [str_repeat('a', 501), 'El campo motivo no puede tener más de 500 caracteres.'],
]);

test('only a ready photo can be hidden', function (PhotoStatus $status) {
    $photo = Photo::factory()->uploadedBy($this->enrollment)->ready()->create(['status' => $status]);

    $this->actingAs($this->admin)
        ->post(route('admin.photos.hide', $photo), ['reason' => 'Reclamo.'])
        ->assertSessionHasErrors(['photo' => 'Solo se puede ocultar una foto lista. Esta todavía se está procesando o no se puede vender.']);

    expect($photo->refresh()->status)->toBe($status)->and($photo->hidden_at)->toBeNull();
})->with([PhotoStatus::Uploaded, PhotoStatus::Processed, PhotoStatus::Failed, PhotoStatus::Duplicate]);

test('a hidden photo is not hidden again', function () {
    $photo = moderatedPhoto($this->enrollment);
    hidePhoto($this->admin, $photo, 'Primer reclamo.');

    $this->actingAs($this->admin)
        ->post(route('admin.photos.hide', $photo), ['reason' => 'Segundo reclamo.'])
        ->assertSessionHasErrors(['photo' => 'Esta foto ya está oculta.']);

    expect($photo->refresh()->hidden_reason)->toBe('Primer reclamo.');
});

test('only the admin hides or shows a photo', function (Role $role) {
    $user = User::factory()->create()->assignRole($role);
    $photo = moderatedPhoto($this->enrollment);

    $this->actingAs($user)->post(route('admin.photos.hide', $photo), ['reason' => 'Reclamo.'])->assertForbidden();
    hidePhoto($this->admin, $photo);
    $this->actingAs($user)->delete(route('admin.photos.unhide', $photo))->assertForbidden();

    expect($photo->refresh()->status)->toBe(PhotoStatus::Hidden);
})->with([Role::Athlete, Role::Photographer, Role::Organizer]);

test('a single photo bought before hiding it still downloads', function () {
    $buyer = User::factory()->create();
    $photo = moderatedPhoto($this->enrollment);
    moderatedOrder($buyer, $this->event, $photo);

    hidePhoto($this->admin, $photo);

    $this->actingAs($buyer)->get(route('purchases.download', $photo))->assertRedirect("https://media.test/{$photo->original_path}");
});

test('an order with a single photo hidden after confirming it can no longer be paid', function () {
    $photo = moderatedPhoto($this->enrollment);
    $order = Order::factory()->for($this->event)->create(['subtotal' => 12000]);
    $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 12000]);

    hidePhoto($this->admin, $photo);

    $this->actingAs($order->buyer)
        ->post(route('orders.pay', $order))
        ->assertSessionHasErrors(['payment' => 'Una foto de esta orden ya no está a la venta. Arma tu carrito de nuevo.']);

    expect(Payment::query()->count())->toBe(0);
});

test('a package photo hidden before the payment is left out of the package', function () {
    $buyer = User::factory()->create();
    $photo = moderatedPhoto($this->enrollment);
    $kept = moderatedPhoto($this->enrollment);
    $order = Order::factory()->for($this->event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);
    $item = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 45000]);
    // Las fotos que cubría al confirmarla.
    $item->photos()->attach([$photo->id, $kept->id]);

    hidePhoto($this->admin, $photo);
    $this->travel(1)->minutes();
    app(RecordSale::class)->handle($order);

    $this->actingAs($buyer)->get(route('purchases.download', $photo))->assertNotFound();
    $this->actingAs($buyer)->get(route('purchases.download', $kept))->assertRedirect();
});

test('a photo shown again goes back to the packages bought while it was hidden', function () {
    $buyer = User::factory()->create();
    $photo = moderatedPhoto($this->enrollment);
    hidePhoto($this->admin, $photo);
    $this->travel(1)->minutes();
    moderatedOrder($buyer, $this->event, '612');

    $this->actingAs($this->admin)->delete(route('admin.photos.unhide', $photo))->assertSessionHasNoErrors();

    $this->actingAs($buyer)->get(route('purchases.download', $photo))->assertRedirect();
});

test('a package bought before hiding the photo keeps it, and one bought after does not get it', function () {
    $before = User::factory()->create();
    $after = User::factory()->create();
    $photo = moderatedPhoto($this->enrollment);
    $kept = moderatedPhoto($this->enrollment);
    moderatedOrder($before, $this->event, '612');

    $this->travel(1)->minutes();
    hidePhoto($this->admin, $photo);
    $this->travel(1)->minutes();
    moderatedOrder($after, $this->event, '612');

    $this->actingAs($before)->get(route('purchases.download', $photo))->assertRedirect();
    $this->actingAs($after)->get(route('purchases.download', $photo))->assertNotFound();
    $this->actingAs($after)->get(route('purchases.download', $kept))->assertRedirect();
});

test('the split of a package counts a photo hidden after the purchase', function () {
    $buyer = User::factory()->create();
    $photo = moderatedPhoto($this->enrollment);
    $order = moderatedOrder($buyer, $this->event, '612');
    $this->travel(1)->minutes();
    hidePhoto($this->admin, $photo);
    $this->event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();

    app(SettlePackage::class)->handle($order->items()->sole());

    expect($order->items()->sole()->snapshots()->pluck('photo_id')->all())->toBe([$photo->id]);
});

test('the admin shows a hidden photo again, and it sells again', function () {
    $photo = moderatedPhoto($this->enrollment);
    hidePhoto($this->admin, $photo);

    $this->actingAs($this->admin)
        ->from(route('admin.photos.hidden.index'))
        ->delete(route('admin.photos.unhide', $photo))
        ->assertRedirect(route('admin.photos.hidden.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => "La foto N.º {$photo->id} se ve de nuevo."]);

    $photo->refresh();
    expect($photo->status)->toBe(PhotoStatus::Ready)
        ->and($photo->hidden_at)->toBeNull()
        ->and($photo->hidden_by)->toBeNull()
        ->and($photo->hidden_reason)->toBeNull()
        ->and(PackagePhotos::query($this->event->id, '612', null)->pluck('id')->all())->toBe([$photo->id]);
});

test('a photo that is not hidden is not shown again', function () {
    $photo = moderatedPhoto($this->enrollment);

    $this->actingAs($this->admin)
        ->delete(route('admin.photos.unhide', $photo))
        ->assertSessionHasErrors(['photo' => 'Esta foto no está oculta.']);
});

test('the hidden photos go newest first, with who hid them and why', function () {
    $older = moderatedPhoto($this->enrollment);
    $newer = moderatedPhoto($this->enrollment);
    // Oculta antes de la 1.19b, sin fecha ni motivo.
    $legacy = moderatedPhoto($this->enrollment);
    $legacy->forceFill(['status' => PhotoStatus::Hidden])->save();
    moderatedPhoto($this->enrollment);

    hidePhoto($this->admin, $older, 'Reclamo del autor.');
    $this->travel(1)->hours();
    hidePhoto($this->admin, $newer, 'La corredora pidió que no se venda.');

    $this->actingAs($this->admin)
        ->get(route('admin.photos.hidden.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('search', null)
            ->where('photo', null)
            ->where('hidden', fn ($photos) => collect($photos)->pluck('id')->all() === [$newer->id, $older->id, $legacy->id])
            ->where('hidden.0.status', 'hidden')
            ->where('hidden.0.reason', 'La corredora pidió que no se venda.')
            ->where('hidden.0.hiddenBy', 'Ana Admin')
            ->where('hidden.0.hiddenAt', now()->toIso8601String())
            ->where('hidden.2.hiddenAt', null)
            ->where('pagination.lastPage', 1));
});

test('the database keeps the hidden fields only on a hidden photo, all together', function (array $fields) {
    $photo = moderatedPhoto($this->enrollment);

    expect(fn () => $photo->forceFill($fields)->save())->toThrow(QueryException::class);
})->with([
    'a ready photo with a date' => [['hidden_at' => now(), 'hidden_by' => null, 'hidden_reason' => null]],
    'a ready photo with everything' => [fn () => ['hidden_at' => now(), 'hidden_by' => User::factory()->create()->id, 'hidden_reason' => 'Reclamo.']],
    'a hidden photo without the reason' => [fn () => ['status' => PhotoStatus::Hidden, 'hidden_at' => now(), 'hidden_by' => User::factory()->create()->id]],
]);

test('the legal pages say how long the photos are kept', function () {
    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('photoRetentionYears', 2));
});
