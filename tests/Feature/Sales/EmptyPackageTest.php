<?php

use App\Actions\Packages\RefundEmptyPackage;
use App\Actions\Packages\SettleEmptyPackages;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\FaceConsentPurpose;
use App\Enums\OrderItemType;
use App\Enums\PackageResolution;
use App\Models\BibDetection;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceConsent;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\EmptyPackageNotice;
use App\Support\EmptyPackageLink;
use App\Support\PackagePhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeRekognition;

/*
 * El paquete sin fotos (§3.3, tarea 1.15b): el aviso al cerrar la subida, el
 * selfie, las fotos sin identificar, la devolución y el plazo.
 *
 * Las cuentas, con un paquete de $40.000 y $1.000 de pasarela: neto 39.000,
 * organizador 5 % = 1.950, fotógrafos 80 % = 31.200, plataforma 5.850. La
 * devolución es 40.000 − 15 % de 40.000 = 34.000.
 */

beforeEach(function () {
    Notification::fake();
    $this->event = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500])->create();
    $this->photographerA = EventPhotographer::factory()->for($this->event)->create();
    $this->photographerB = EventPhotographer::factory()->for($this->event)->create();
});

/**
 * Un paquete del dorsal pagado antes del cierre de la subida y repartido
 * sin fotos al cerrarla.
 */
function emptyPackage(Event $event, string $bib = '612'): Entitlement
{
    $order = Order::factory()->for($event)->paid()->create(['subtotal' => 40000]);
    $order->forceFill(['gateway_fee' => 1000])->save();
    $item = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => $bib, 'price' => 40000]);

    app(RecordSale::class)->handle($order);
    $event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();
    app(SettlePackage::class)->handle($item);

    return $item->entitlement()->sole();
}

/**
 * Una foto lista y procesada del todo, sin dorsal confirmado.
 */
function emptyPackagePhoto(EventPhotographer $enrollment): Photo
{
    return Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
}

/**
 * Las partes del ítem del paquete, como «tipo:beneficiario» => monto sumado.
 *
 * @return array<string, int>
 */
function emptyPackageLedger(Entitlement $entitlement): array
{
    return LedgerEntry::query()
        ->where('order_item_id', $entitlement->order_item_id)
        ->get()
        ->groupBy(fn (LedgerEntry $entry): string => "{$entry->beneficiary_type->value}:{$entry->beneficiary_id}")
        ->map(fn ($entries): int => (int) $entries->sum('amount'))
        ->sortKeys()
        ->all();
}

/**
 * Entra a la página del paquete como quien abrió el enlace del correo.
 */
function openEmptyPackage(Entitlement $entitlement): void
{
    test()->get(EmptyPackageLink::for($entitlement))->assertRedirect(route('packages.show', $entitlement));
}

test('a package left without photos keeps the photographers part unassigned and emails the buyer the steps', function () {
    $entitlement = emptyPackage($this->event);

    expect($entitlement->isAwaitingPhotos())->toBeTrue()
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            'photographer:' => 31200,
            'platform:' => 5850,
        ]);

    Notification::assertSentTo($entitlement->buyer, EmptyPackageNotice::class, function (EmptyPackageNotice $notice) use ($entitlement): bool {
        $mail = $notice->toMail($entitlement->buyer);
        $deadline = $this->event->emptyPackageDeadline();

        return $mail->actionUrl !== null
            && str_contains($mail->actionUrl, route('packages.show', $entitlement, false))
            && str_contains(implode(' ', $mail->introLines), '$34.000')
            && str_contains(implode(' ', $mail->introLines), $deadline->translatedFormat('j \d\e F \d\e Y'))
            && str_contains(implode(' ', $mail->introLines), 'dorsal 612');
    });
});

test('the deadline is the configured days after the upload closes', function () {
    config(['photospeed.empty_package_days' => 30]);
    $this->event->rules->forceFill(['upload_deadline' => '2026-11-01 23:59:59'])->save();

    expect($this->event->emptyPackageDeadline()->toDateTimeString())->toBe('2026-12-01 23:59:59')
        ->and((int) config('photospeed.empty_package_days'))->toBeLessThan((int) config('photospeed.face_data_retention_days'));
});

test('a package with photos sends no email', function () {
    BibDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['bib_number' => '612']);

    $entitlement = emptyPackage($this->event);

    expect($entitlement->isAwaitingPhotos())->toBeFalse();
    Notification::assertNotSentTo($entitlement->buyer, EmptyPackageNotice::class);
});

test('a package paid after its deadline sends no email', function () {
    $this->event->rules->forceFill(['upload_deadline' => now()->subDays(31)])->save();
    $order = Order::factory()->for($this->event)->paid()->create(['subtotal' => 40000]);
    $item = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 40000]);

    app(RecordSale::class)->handle($order);

    expect($item->fresh()->settled_at)->not->toBeNull();
    Notification::assertNotSentTo($order->buyer, EmptyPackageNotice::class);
});

test('the email link opens the package in this browser without the signature in the url', function () {
    $entitlement = emptyPackage($this->event);

    $this->get(route('packages.show', $entitlement))->assertNotFound();

    openEmptyPackage($entitlement);

    $this->get(route('packages.show', $entitlement))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/packages/show')
            ->where('event.slug', $this->event->slug)
            ->where('package.id', $entitlement->id)
            ->where('package.bib', '612')
            ->where('package.price', 40000)
            ->where('package.state', 'open')
            ->where('package.refundAmount', 34000)
            ->where('package.deadline', $this->event->emptyPackageDeadline()->toIso8601String())
            ->where('selfie', null)
            ->has('photos', 0));
});

test('the buyer sees the package with their account, and nobody else does', function () {
    $entitlement = emptyPackage($this->event);

    $this->actingAs($entitlement->buyer)->get(route('packages.show', $entitlement))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('packages.show', $entitlement))->assertNotFound();
});

test('a tampered or expired link does not open the package', function () {
    $entitlement = emptyPackage($this->event);
    $other = emptyPackage($this->event, '700');

    $this->get(str_replace("/paquetes/{$entitlement->id}", "/paquetes/{$other->id}", EmptyPackageLink::for($entitlement)))->assertNotFound();

    $link = EmptyPackageLink::for($entitlement);
    $this->travelTo($this->event->emptyPackageDeadline()->addMinute());

    $this->get($link)->assertNotFound();
});

test('a package that had photos has no page', function () {
    BibDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['bib_number' => '612']);
    $entitlement = emptyPackage($this->event);

    $this->actingAs($entitlement->buyer)->get(route('packages.show', $entitlement))->assertNotFound();
});

test('the selfie finds the buyer, who confirms it and gets the photos of their face split among their photographers', function () {
    $rekognition = FakeRekognition::bind();
    $entitlement = emptyPackage($this->event);
    $person = FacePerson::factory()->for($this->event)->create();
    $faceA = FaceDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['face_person_id' => $person->id]);
    FaceDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['face_person_id' => $person->id]);
    $faceB = FaceDetection::factory()->for(emptyPackagePhoto($this->photographerB))->create(['face_person_id' => $person->id]);
    // Otra persona: no entra.
    FaceDetection::factory()->for(emptyPackagePhoto($this->photographerB))->create(['face_person_id' => FacePerson::factory()->for($this->event)->create()->id]);
    openEmptyPackage($entitlement);

    $rekognition->finds([$faceA->rekognition_face_id => 99.0]);
    $this->post(route('packages.selfie.store', $entitlement), ['selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 1000)])
        ->assertRedirect(route('packages.show', $entitlement))
        ->assertSessionHasNoErrors();

    expect(FaceConsent::query()->sole())
        ->purpose->toBe(FaceConsentPurpose::Search)
        ->event_id->toBe($this->event->id)
        ->email->toBe($entitlement->buyer_email);

    $this->get(route('packages.show', $entitlement))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selfie.found', true)
            ->has('selfie.photos', 3));

    $this->post(route('packages.selfie.confirm', $entitlement))
        ->assertRedirect(route('packages.show', $entitlement))
        ->assertSessionHasNoErrors();

    $entitlement->refresh();

    // 31.200 entre 3 fotos: A aportó 2 y B 1.
    expect($entitlement->resolution)->toBe(PackageResolution::Selfie)
        ->and($entitlement->face_person_id)->toBe($person->id)
        ->and($entitlement->bib_number)->toBe('612')
        ->and($entitlement->orderItem->snapshots()->count())->toBe(3)
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            "photographer:{$this->photographerA->user_id}" => 20800,
            "photographer:{$this->photographerB->user_id}" => 10400,
            'platform:' => 5850,
        ]);

    $this->get(route('packages.show', $entitlement))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package.state', 'selfie')
            ->where('selfie', null)
            ->has('photos', 3)
            ->where('photos', fn ($photos) => collect($photos)->pluck('id')->contains($faceB->photo_id)));
});

test('a selfie that finds nobody changes nothing', function () {
    $rekognition = FakeRekognition::bind();
    $entitlement = emptyPackage($this->event);
    openEmptyPackage($entitlement);

    $rekognition->finds([]);
    $this->post(route('packages.selfie.store', $entitlement), ['selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 1000)]);

    $this->get(route('packages.show', $entitlement))
        ->assertInertia(fn (Assert $page) => $page->where('selfie', ['found' => false, 'photos' => []]));

    $this->post(route('packages.selfie.confirm', $entitlement))->assertSessionHasErrors('package');

    expect($entitlement->refresh()->resolution)->toBeNull()
        ->and($entitlement->face_person_id)->toBeNull();
});

test('confirming without a selfie search is refused', function () {
    $entitlement = emptyPackage($this->event);
    openEmptyPackage($entitlement);

    $this->post(route('packages.selfie.confirm', $entitlement))->assertSessionHasErrors('package');
});

test('a person who no longer has ready photos does not resolve the package', function () {
    $entitlement = emptyPackage($this->event);
    $person = FacePerson::factory()->for($this->event)->create();
    openEmptyPackage($entitlement);
    session([
        'packages.'.$entitlement->id.'.selfie' => ['people' => [$person->id], 'faces' => []],
    ]);

    $this->post(route('packages.selfie.confirm', $entitlement))->assertSessionHasErrors('package');

    // La persona unida se deshace con la transacción.
    expect($entitlement->refresh()->face_person_id)->toBeNull()
        ->and($entitlement->resolution)->toBeNull();
});

test('the selfie is not offered after the event deleted its faces', function () {
    FakeRekognition::bind();
    $entitlement = emptyPackage($this->event);
    $this->event->forceFill(['faces_deleted_at' => now()])->save();
    openEmptyPackage($entitlement);

    $this->post(route('packages.selfie.store', $entitlement), ['selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 1000)])
        ->assertSessionHasErrors('selfie');

    expect(FaceConsent::query()->count())->toBe(0);
});

test('the buyer chooses unidentified photos and they are split among the photographers who took them', function () {
    $entitlement = emptyPackage($this->event);
    $chosen = [emptyPackagePhoto($this->photographerA), emptyPackagePhoto($this->photographerB)];
    $identified = emptyPackagePhoto($this->photographerB);
    BibDetection::factory()->for($identified)->create(['bib_number' => '900']);
    openEmptyPackage($entitlement);

    $this->get(route('packages.photos.show', $entitlement))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/packages/photos')
            ->where('package.maxPhotos', 20)
            ->has('photos', 2));

    $this->post(route('packages.photos.store', $entitlement), ['photos' => [$chosen[0]->id, $chosen[1]->id]])
        ->assertRedirect(route('packages.show', $entitlement))
        ->assertSessionHasNoErrors();

    $entitlement->refresh();

    expect($entitlement->resolution)->toBe(PackageResolution::Photos)
        ->and($entitlement->photos()->pluck('photos.id')->sort()->values()->all())->toBe([$chosen[0]->id, $chosen[1]->id])
        ->and(PackagePhotos::of($entitlement)->count())->toBe(2)
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            "photographer:{$this->photographerA->user_id}" => 15600,
            "photographer:{$this->photographerB->user_id}" => 15600,
            'platform:' => 5850,
        ]);
});

test('only unidentified photos of the event, and up to 20, can be chosen', function () {
    $entitlement = emptyPackage($this->event);
    $identified = emptyPackagePhoto($this->photographerA);
    BibDetection::factory()->for($identified)->create(['bib_number' => '900']);
    $otherEvent = emptyPackagePhoto(EventPhotographer::factory()->create());
    openEmptyPackage($entitlement);

    $this->post(route('packages.photos.store', $entitlement), ['photos' => [emptyPackagePhoto($this->photographerA)->id, $identified->id]])
        ->assertSessionHasErrors('photos');
    $this->post(route('packages.photos.store', $entitlement), ['photos' => [$otherEvent->id]])
        ->assertSessionHasErrors('photos');
    $this->post(route('packages.photos.store', $entitlement), ['photos' => range(1, 21)])
        ->assertSessionHasErrors('photos');
    $this->post(route('packages.photos.store', $entitlement), ['photos' => []])
        ->assertSessionHasErrors('photos');

    expect($entitlement->refresh()->resolution)->toBeNull()
        ->and($entitlement->photos()->count())->toBe(0);
});

test('the refund is what was paid minus the platform fee, and the ledger keeps only the platform fee minus the gateway', function () {
    $entitlement = emptyPackage($this->event);
    openEmptyPackage($entitlement);

    $this->post(route('packages.refund', $entitlement))
        ->assertRedirect(route('packages.show', $entitlement))
        ->assertSessionHasNoErrors();

    $entitlement->refresh();

    // Plataforma: 15 % de 40.000 = 6.000, menos 1.000 de la pasarela.
    expect($entitlement->resolution)->toBe(PackageResolution::Refund)
        ->and($entitlement->refund_amount)->toBe(34000)
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 0,
            'platform:' => 5000,
        ])
        ->and(LedgerEntry::query()->where('order_item_id', $entitlement->order_item_id)->whereNull('beneficiary_id')->where('beneficiary_type', 'photographer')->exists())->toBeFalse()
        ->and((int) LedgerEntry::query()->sum('amount') + 1000 + 34000)->toBe(40000);

    $this->get(route('packages.show', $entitlement))
        ->assertInertia(fn (Assert $page) => $page
            ->where('package.state', 'refund')
            ->where('package.refundAmount', 34000));
});

test('the refund adjustment frees up with the part it cancels, or now if that part is already free', function (int $daysLater, bool $withHeldPart) {
    $entitlement = emptyPackage($this->event);
    $organizerPart = LedgerEntry::query()->where('order_item_id', $entitlement->order_item_id)->where('beneficiary_type', 'organizer')->sole();
    $this->travel($daysLater)->days();

    app(RefundEmptyPackage::class)->handle($entitlement);

    $adjustment = LedgerEntry::query()->where('order_item_id', $entitlement->order_item_id)->where('beneficiary_type', 'organizer')->whereKeyNot($organizerPart->id)->sole();

    // Retenida, se liberan juntas y el saldo disponible no queda negativo (1.17).
    expect($adjustment->amount)->toBe(-$organizerPart->amount)
        ->and($withHeldPart
            ? $adjustment->available_at->equalTo($organizerPart->available_at)
            : $adjustment->available_at->between($organizerPart->available_at, now()))->toBeTrue();
})->with([
    'within the hold' => [1, true],
    // La retención inicial es de 8 días (platform_settings.balance_hold_days).
    'after the hold' => [9, false],
]);

test('a refunded package gives no access to the photos of its bib that appear later', function () {
    $entitlement = emptyPackage($this->event);
    openEmptyPackage($entitlement);
    $this->post(route('packages.refund', $entitlement));

    BibDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['bib_number' => '612']);
    app(SettleEmptyPackages::class)->handle();

    expect(PackagePhotos::of($entitlement->refresh())->count())->toBe(0)
        ->and($entitlement->resolution)->toBe(PackageResolution::Refund);
});

test('a package is resolved only once', function () {
    $entitlement = emptyPackage($this->event);
    $photo = emptyPackagePhoto($this->photographerA);
    openEmptyPackage($entitlement);

    $this->post(route('packages.photos.store', $entitlement), ['photos' => [$photo->id]])->assertSessionHasNoErrors();
    $ledger = emptyPackageLedger($entitlement);

    $this->post(route('packages.refund', $entitlement))->assertSessionHasErrors('package');
    $this->post(route('packages.photos.store', $entitlement), ['photos' => [emptyPackagePhoto($this->photographerB)->id]])->assertSessionHasErrors('package');
    $this->get(route('packages.photos.show', $entitlement))->assertRedirect(route('packages.show', $entitlement));

    expect(emptyPackageLedger($entitlement))->toBe($ledger)
        ->and($entitlement->refresh()->resolution)->toBe(PackageResolution::Photos)
        ->and($entitlement->photos()->count())->toBe(1);
});

test('after the deadline the buyer can no longer resolve the package', function () {
    $entitlement = emptyPackage($this->event);
    $photo = emptyPackagePhoto($this->photographerA);
    openEmptyPackage($entitlement);

    $this->travelTo($this->event->emptyPackageDeadline()->addMinute());

    $this->get(route('packages.show', $entitlement))
        ->assertInertia(fn (Assert $page) => $page->where('package.state', 'expired'));
    $this->post(route('packages.refund', $entitlement))->assertSessionHasErrors('package');
    $this->post(route('packages.photos.store', $entitlement), ['photos' => [$photo->id]])->assertSessionHasErrors('package');

    expect($entitlement->refresh()->resolution)->toBeNull();
});

test('sales:settle resolves the package when photos of its bib appear before the deadline', function () {
    $entitlement = emptyPackage($this->event);
    BibDetection::factory()->for(emptyPackagePhoto($this->photographerB))->create(['bib_number' => '612']);

    $this->artisan('sales:settle')->assertSuccessful();

    $entitlement->refresh();

    expect($entitlement->resolution)->toBe(PackageResolution::Identified)
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            "photographer:{$this->photographerB->user_id}" => 31200,
            'platform:' => 5850,
        ]);
});

test('sales:settle leaves a package without photos alone until its deadline', function () {
    $entitlement = emptyPackage($this->event);

    app(SettleEmptyPackages::class)->handle();

    expect($entitlement->refresh()->resolution)->toBeNull()
        ->and(emptyPackageLedger($entitlement))->toHaveKey('photographer:');
});

test('after the deadline sales:settle gives the unassigned part to the platform, and later photos do not change it', function () {
    $entitlement = emptyPackage($this->event);
    $this->travelTo($this->event->emptyPackageDeadline()->addMinute());

    $this->artisan('sales:settle')->assertSuccessful();

    $entitlement->refresh();

    expect($entitlement->resolution)->toBe(PackageResolution::Expired)
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            'platform:' => 37050,
        ]);

    BibDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['bib_number' => '612']);
    app(SettleEmptyPackages::class)->handle();

    expect(emptyPackageLedger($entitlement->refresh()))->toBe([
        "organizer:{$this->event->organizer_id}" => 1950,
        'platform:' => 37050,
    ])
        ->and(PackagePhotos::of($entitlement)->count())->toBe(1);
});

test('photos that appear in the last minutes of the deadline are split among their photographers, not given to the platform', function () {
    $entitlement = emptyPackage($this->event);
    $deadline = $this->event->emptyPackageDeadline();

    // La pasada anterior: todavía sin fotos.
    $this->travelTo($deadline->subMinutes(10));
    $this->artisan('sales:settle')->assertSuccessful();
    expect($entitlement->refresh()->resolution)->toBeNull();

    // El organizador identifica una foto 5 minutos antes del plazo.
    $this->travelTo($deadline->subMinutes(5));
    BibDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['bib_number' => '612']);

    // La siguiente pasada ya es después del plazo.
    $this->travelTo($deadline->addMinutes(1));
    $this->artisan('sales:settle')->assertSuccessful();

    $entitlement->refresh();

    expect($entitlement->resolution)->toBe(PackageResolution::Identified)
        ->and($entitlement->orderItem->snapshots()->count())->toBe(1)
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            "photographer:{$this->photographerA->user_id}" => 31200,
            'platform:' => 5850,
        ]);
});

test('the face package of a buyer who erased their faces before paying also gets the steps', function () {
    $person = FacePerson::factory()->for($this->event)->create(['faces_erased_at' => now()]);
    $order = Order::factory()->for($this->event)->paid()->create(['subtotal' => 40000]);
    $item = $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $person->id, 'price' => 40000]);

    app(RecordSale::class)->handle($order);
    $this->event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();
    app(SettlePackage::class)->handle($item);

    $entitlement = $item->entitlement()->sole();

    expect($entitlement->isAwaitingPhotos())->toBeTrue();
    Notification::assertSentTo($entitlement->buyer, EmptyPackageNotice::class, fn (EmptyPackageNotice $notice): bool => str_contains(implode(' ', $notice->toMail($entitlement->buyer)->introLines), 'fotos tuyas'));
});

test('order items only reach the empty package flow once settled', function () {
    $order = Order::factory()->for($this->event)->paid()->create(['subtotal' => 40000]);
    $item = $order->items()->create(['type' => OrderItemType::Package, 'bib_number' => '612', 'price' => 40000]);
    app(RecordSale::class)->handle($order);

    expect(OrderItem::query()->find($item->id)->settled_at)->toBeNull()
        ->and($item->entitlement()->sole()->isAwaitingPhotos())->toBeFalse()
        ->and(Entitlement::query()->awaitingPhotos()->count())->toBe(0);
});

test('a refund asked for after photos of the package appeared resolves it with them instead', function () {
    $entitlement = emptyPackage($this->event);
    openEmptyPackage($entitlement);
    // El organizador identificó una foto y sales:settle todavía no pasa.
    BibDetection::factory()->for(emptyPackagePhoto($this->photographerA))->create(['bib_number' => '612']);

    $this->post(route('packages.refund', $entitlement))->assertSessionHasErrors('package');

    $entitlement->refresh();

    expect($entitlement->resolution)->toBe(PackageResolution::Identified)
        ->and($entitlement->refund_amount)->toBeNull()
        ->and(emptyPackageLedger($entitlement))->toBe([
            "organizer:{$this->event->organizer_id}" => 1950,
            "photographer:{$this->photographerA->user_id}" => 31200,
            'platform:' => 5850,
        ]);
});

test('the refund adds up when the organizer takes nothing', function () {
    $event = Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 0])->create();
    $entitlement = emptyPackage($event);
    openEmptyPackage($entitlement);

    $this->post(route('packages.refund', $entitlement))->assertSessionHasNoErrors();

    expect($entitlement->refresh()->refund_amount)->toBe(34000)
        ->and(emptyPackageLedger($entitlement))->toBe(['platform:' => 5000]);
});

test('the selfie gives a face package left without photos the person it found', function () {
    $rekognition = FakeRekognition::bind();
    $erased = FacePerson::factory()->for($this->event)->create(['faces_erased_at' => now()]);
    $order = Order::factory()->for($this->event)->paid()->create(['subtotal' => 40000]);
    $order->forceFill(['gateway_fee' => 1000])->save();
    $item = $order->items()->create(['type' => OrderItemType::Package, 'face_person_id' => $erased->id, 'price' => 40000]);
    app(RecordSale::class)->handle($order);
    $this->event->rules->forceFill(['upload_deadline' => now()->subHour()])->save();
    app(SettlePackage::class)->handle($item);
    $entitlement = $item->entitlement()->sole();

    $found = FacePerson::factory()->for($this->event)->create();
    $face = FaceDetection::factory()->for(emptyPackagePhoto($this->photographerB))->create(['face_person_id' => $found->id]);
    openEmptyPackage($entitlement);

    $rekognition->finds([$face->rekognition_face_id => 99.0]);
    $this->post(route('packages.selfie.store', $entitlement), ['selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 1000)]);
    $this->post(route('packages.selfie.confirm', $entitlement))->assertSessionHasNoErrors();

    $entitlement->refresh();

    expect($entitlement->resolution)->toBe(PackageResolution::Selfie)
        ->and($entitlement->face_person_id)->toBe($found->id)
        ->and($entitlement->bib_number)->toBeNull()
        ->and(emptyPackageLedger($entitlement))->toHaveKey("photographer:{$this->photographerB->user_id}", 31200);
});
