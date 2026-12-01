<?php

use App\Actions\Sales\RecordSale;
use App\Enums\OrderItemType;
use App\Models\BibDetection;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\PackagePhotos;
use Illuminate\Support\Facades\Notification;

/**
 * `packages:keep-bib-photos` (tarea 1.36): el paquete por cara comprado sin
 * dorsal no pierde las fotos de su dorsal que la regla vieja le daba.
 */
beforeEach(function () {
    Notification::fake();
    $this->event = Event::factory()->published()->create();
    $this->enrollment = EventPhotographer::factory()->create(['event_id' => $this->event->id]);
    $this->person = FacePerson::factory()->for($this->event)->create();

    // Su cara, cuando lo compró por selfie sin dorsal.
    $mine = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    FaceDetection::factory()->for($mine)->create(['face_person_id' => $this->person->id]);

    $order = Order::factory()->for($this->event)->paid()->create();
    $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $this->person->id, 'price' => 40000]);
    app(RecordSale::class)->handle($order);
    $this->package = Entitlement::query()->sole();

    // Después la cara le dio el 201.
    $this->person->forceFill(['bib_number' => '201'])->save();

    // Su 201 de espalda: la regla nueva lo cubre.
    $back = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    BibDetection::factory()->for($back)->create(['bib_number' => '201']);

    // Su 201 unido a la cara de otra persona: la regla nueva se lo quita.
    $this->group = Photo::factory()->uploadedBy($this->enrollment)->ready()->create();
    $other = FaceDetection::factory()->for($this->group)->create(['face_person_id' => FacePerson::factory()->for($this->event)->create()->id]);
    BibDetection::factory()->for($this->group)->create(['bib_number' => '201', 'face_detection_id' => $other->id]);
});

test('the dry run lists the packages that would lose photos and saves nothing', function () {
    $this->artisan('packages:keep-bib-photos', ['--dry-run' => true])
        ->expectsTable(['Derecho', 'Orden', 'Evento', 'Dorsal', 'Fotos'], [[
            $this->package->id, $this->package->orderItem->order_id, $this->event->slug, '201', 1,
        ]])
        ->expectsOutputToContain('1 paquetes perderían 1 fotos')
        ->assertSuccessful();

    expect($this->package->photos()->count())->toBe(0)
        ->and(PackagePhotos::of($this->package)->whereKey($this->group->id)->exists())->toBeFalse();
});

test('it keeps those photos in the package, once', function () {
    $this->artisan('packages:keep-bib-photos')
        ->expectsOutputToContain('Se guardaron 1 fotos en 1 paquetes')
        ->assertSuccessful();

    expect($this->package->photos()->pluck('photos.id')->all())->toBe([$this->group->id])
        ->and(PackagePhotos::of($this->package)->whereKey($this->group->id)->exists())->toBeTrue();

    $this->artisan('packages:keep-bib-photos')
        ->expectsOutputToContain('Ningún paquete por cara pierde fotos')
        ->assertSuccessful();
});

test('a package of a bib, or of a person still without a bib, is left alone', function () {
    $this->person->forceFill(['bib_number' => null])->save();
    $buyer = User::factory()->create();
    $order = Order::factory()->for($this->event)->paid()->create(['buyer_id' => $buyer->id, 'buyer_email' => $buyer->email]);
    $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => '201', 'price' => 40000]);
    app(RecordSale::class)->handle($order);

    $this->artisan('packages:keep-bib-photos')
        ->expectsOutputToContain('Ningún paquete por cara pierde fotos')
        ->assertSuccessful();
});
