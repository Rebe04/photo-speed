<?php

use App\Actions\Payments\ApplyPaymentUpdate;
use App\Actions\Sales\RecordSale;
use App\Actions\Sales\SettlePackage;
use App\Enums\BeneficiaryType;
use App\Enums\BibDetectionStatus;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Entitlement;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\PlatformSetting;
use App\Payments\PaymentUpdate;
use App\Support\PackagePhotos;
use App\Support\Revenue;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/*
 * Lo que sale de una orden pagada (§3.2, §3.3 y §4.3, tarea 1.15): los
 * derechos de descarga y el reparto en el libro contable, y el reparto de
 * los paquetes entre sus fotógrafos al cerrar la subida.
 */

/**
 * Un evento publicado, con la subida abierta hasta dentro de unos días.
 *
 * @param  array<string, mixed>  $rules
 */
function saleEvent(array $rules = []): Event
{
    return Event::factory()->published(['platform_fee_bps' => 1500, 'organizer_fee_bps' => 500, ...$rules])->create();
}

function salePhotographer(Event $event): EventPhotographer
{
    return EventPhotographer::factory()->for($event)->create();
}

/**
 * Fotos listas del fotógrafo, ya procesadas del todo, con el dorsal
 * confirmado.
 *
 * @return Collection<int, Photo>
 */
function saleBibPhotos(EventPhotographer $enrollment, string $bib, int $count = 1): Collection
{
    return collect(range(1, $count))->map(function () use ($enrollment, $bib): Photo {
        $photo = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
        BibDetection::factory()->for($photo)->create(['bib_number' => $bib]);

        return $photo;
    });
}

/**
 * Una orden pagada del evento con esos ítems: una foto suelta, o el
 * paquete de un dorsal o de una persona.
 *
 * @param  list<Photo|string|FacePerson>  $items
 */
function salePaidOrder(Event $event, array $items, ?int $gatewayFee = null, ?int $packagePrice = null): Order
{
    $lines = array_map(fn (Photo|string|FacePerson $item): array => match (true) {
        $item instanceof Photo => ['type' => OrderItemType::Photo, 'photo_id' => $item->id, 'price' => $event->rules->photo_price],
        $item instanceof FacePerson => ['type' => OrderItemType::Package, 'face_person_id' => $item->id, 'price' => $packagePrice ?? $event->rules->package_price],
        default => ['type' => OrderItemType::Package, 'bib_number' => $item, 'price' => $packagePrice ?? $event->rules->package_price],
    }, $items);

    $order = Order::factory()->for($event)->paid()->create(['subtotal' => array_sum(array_column($lines, 'price'))]);

    if ($gatewayFee !== null) {
        $order->forceFill(['gateway_fee' => $gatewayFee])->save();
    }

    $order->items()->createMany($lines);

    return $order;
}

function recordSale(Order $order): void
{
    app(RecordSale::class)->handle($order);
}

function closeUpload(Event $event, int $hoursAgo = 1): void
{
    $event->rules->forceFill(['upload_deadline' => now()->subHours($hoursAgo)])->save();
}

function settlePackage(OrderItem $item): void
{
    app(SettlePackage::class)->handle($item);
}

/**
 * Las partes del ítem, como «tipo:beneficiario» => monto.
 *
 * @return array<string, int>
 */
function ledgerOf(OrderItem $item): array
{
    return LedgerEntry::query()
        ->where('order_item_id', $item->id)
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (LedgerEntry $entry): array => ["{$entry->beneficiary_type->value}:{$entry->beneficiary_id}" => $entry->amount])
        ->all();
}

test('a paid photo gives its buyer the right to it and splits the price after the gateway fee', function () {
    $event = saleEvent();
    $photo = saleBibPhotos(salePhotographer($event), '612')->first();
    $order = salePaidOrder($event, [$photo], gatewayFee: 1000);

    recordSale($order);

    $item = $order->items()->sole();
    $entitlement = Entitlement::query()->sole();

    // Neto 11.000: organizador 5 % = 550, fotógrafo 80 % = 8.800, plataforma 1.650.
    expect($entitlement->only(['buyer_id', 'buyer_email', 'event_id', 'photo_id', 'bib_number', 'face_person_id', 'order_item_id']))->toBe([
        'buyer_id' => $order->buyer_id,
        'buyer_email' => $order->buyer_email,
        'event_id' => $event->id,
        'photo_id' => $photo->id,
        'bib_number' => null,
        'face_person_id' => null,
        'order_item_id' => $item->id,
    ])
        ->and($entitlement->type)->toBe(OrderItemType::Photo)
        ->and(ledgerOf($item))->toBe([
            'platform:' => 1650,
            "organizer:{$event->organizer_id}" => 550,
            "photographer:{$photo->photographer_id}" => 8800,
        ]);
});

test('each part waits the retention days after the payment', function () {
    PlatformSetting::current()->update(['balance_hold_days' => 20]);
    $this->freezeSecond();
    $event = saleEvent();
    $order = salePaidOrder($event, [saleBibPhotos(salePhotographer($event), '612')->first()]);

    recordSale($order);

    LedgerEntry::query()->get()->each(fn (LedgerEntry $entry) => expect($entry->status)->toBe(LedgerEntryStatus::Pending)
        ->and($entry->available_at->equalTo($order->paid_at->addDays(20)))->toBeTrue());
});

test('no part is available before the withdrawal period ends, even with fewer retention days', function () {
    PlatformSetting::current()->update(['balance_hold_days' => 2]);
    // Pagada el viernes 9 de octubre de 2026: el lunes 12 es festivo, así
    // que el quinto día hábil es el lunes 19, al final del día.
    $this->travelTo(CarbonImmutable::parse('2026-10-09 15:00', 'America/Bogota'));
    $event = saleEvent();
    $order = salePaidOrder($event, [saleBibPhotos(salePhotographer($event), '612')->first()]);

    recordSale($order);

    LedgerEntry::query()->get()->each(fn (LedgerEntry $entry) => expect($entry->available_at->toIso8601String())->toBe('2026-10-19T23:59:59-05:00'));
});

test('with the default retention days a holiday can still make the withdrawal period end later', function () {
    // Pagada el sábado 5 de diciembre de 2026: los 8 días de retención vencen
    // el domingo 13, pero el martes 8 es festivo y el quinto día hábil es el
    // lunes 14, al final del día.
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00', 'America/Bogota'));
    $event = saleEvent();
    $order = salePaidOrder($event, [saleBibPhotos(salePhotographer($event), '612')->first()]);

    recordSale($order);

    expect(PlatformSetting::current()->balance_hold_days)->toBe(8);
    LedgerEntry::query()->get()->each(fn (LedgerEntry $entry) => expect($entry->available_at->toIso8601String())->toBe('2026-12-14T23:59:59-05:00'));
});

test('an organizer at zero percent gets no part', function () {
    $event = saleEvent(['organizer_fee_bps' => 0]);
    $photo = saleBibPhotos(salePhotographer($event), '612')->first();
    $order = salePaidOrder($event, [$photo], gatewayFee: 1000);

    recordSale($order);

    expect(ledgerOf($order->items()->sole()))->toBe([
        'platform:' => 1650,
        "photographer:{$photo->photographer_id}" => 9350,
    ]);
});

test('the fee of an order with several items is shared and everything adds up to what was charged', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    $photos = saleBibPhotos($enrollment, '612', 2);
    $order = salePaidOrder($event, [...$photos, '1534']);

    recordSale($order);

    expect($order->gateway_fee)->toBe(Revenue::gatewayFee(12000 + 12000 + 45000))
        ->and((int) LedgerEntry::query()->sum('amount') + $order->gateway_fee)->toBe($order->subtotal)
        ->and(Entitlement::query()->count())->toBe(3);
});

test('the fees of the event are the ones at the payment', function () {
    $event = saleEvent();
    $photo = saleBibPhotos(salePhotographer($event), '612')->first();
    $order = salePaidOrder($event, [$photo], gatewayFee: 1000);

    recordSale($order);
    $event->rules->forceFill(['organizer_fee_bps' => 800])->save();
    recordSale($order);

    expect(ledgerOf($order->items()->sole())["organizer:{$event->organizer_id}"])->toBe(550);
});

test('recording a sale twice changes nothing', function () {
    $event = saleEvent();
    $order = salePaidOrder($event, [saleBibPhotos(salePhotographer($event), '612')->first(), '612']);

    recordSale($order);
    recordSale($order);

    expect(Entitlement::query()->count())->toBe(2)
        ->and(LedgerEntry::query()->count())->toBe(6);
});

test('an order that is not paid gets nothing', function (OrderStatus $status) {
    $event = saleEvent();
    $order = salePaidOrder($event, ['612']);
    $order->forceFill(['status' => $status])->save();

    recordSale($order);

    expect(Entitlement::query()->exists())->toBeFalse()
        ->and(LedgerEntry::query()->exists())->toBeFalse();
})->with([OrderStatus::Pending, OrderStatus::Expired, OrderStatus::Refunded]);

test('a package keeps the part of the photographers unassigned until the upload closes', function () {
    $event = saleEvent(['platform_fee_bps' => 1200, 'organizer_fee_bps' => 800]);
    saleBibPhotos(salePhotographer($event), '612', 3);
    $order = salePaidOrder($event, ['612'], gatewayFee: 1300);

    recordSale($order);

    $item = $order->items()->sole();

    expect(ledgerOf($item))->toBe([
        'platform:' => 5244,
        "organizer:{$event->organizer_id}" => 3496,
        'photographer:' => 34960,
    ])
        ->and($item->fresh()->settled_at)->toBeNull()
        ->and($item->snapshots()->exists())->toBeFalse()
        ->and(Entitlement::query()->sole()->bib_number)->toBe('612');
});

test('at the close of the upload a package is split by the photos each photographer gave, as in the example', function () {
    $event = saleEvent(['platform_fee_bps' => 1200, 'organizer_fee_bps' => 800]);
    $a = salePhotographer($event);
    $b = salePhotographer($event);
    saleBibPhotos($a, '612', 4);
    $order = salePaidOrder($event, ['612'], gatewayFee: 1300);
    recordSale($order);

    // Las que se suben después de la compra también cuentan.
    saleBibPhotos($a, '612', 2);
    saleBibPhotos($b, '612', 2);
    closeUpload($event);
    $this->artisan('sales:settle')->assertSuccessful();

    $item = $order->items()->sole();

    expect(ledgerOf($item))->toBe([
        'platform:' => 5244,
        "organizer:{$event->organizer_id}" => 3496,
        "photographer:{$a->user_id}" => 26220,
        "photographer:{$b->user_id}" => 8740,
    ])
        ->and($item->fresh()->settled_at)->not->toBeNull()
        ->and($item->snapshots()->count())->toBe(8)
        ->and($item->snapshots()->where('photographer_id', $b->user_id)->count())->toBe(2);
});

test('the rounding of a package goes to the platform', function () {
    $event = saleEvent();
    $photographers = collect(range(1, 3))->map(fn (): EventPhotographer => salePhotographer($event));
    $photographers->each(fn (EventPhotographer $enrollment) => saleBibPhotos($enrollment, '612'));
    // Neto 45.000 − 2.252 = 42.748: organizador 2.137, fotógrafos 34.198, plataforma 6.413.
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    closeUpload($event);

    settlePackage($order->items()->sole());

    $ledger = ledgerOf($order->items()->sole());

    expect($ledger['platform:'])->toBe(6413 + 1)
        ->and($photographers->map(fn (EventPhotographer $enrollment): int => $ledger["photographer:{$enrollment->user_id}"])->all())->toBe([11399, 11399, 11399])
        ->and(array_sum($ledger) + $order->gateway_fee)->toBe(45000);
});

test('the parts of the photographers keep the retention of the payment', function () {
    $event = saleEvent();
    saleBibPhotos(salePhotographer($event), '612');
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    $availableAt = LedgerEntry::query()->firstOrFail()->available_at;

    $this->travel(3)->days();
    closeUpload($event);
    settlePackage($order->items()->sole());

    expect(LedgerEntry::query()->get()->every(fn (LedgerEntry $entry): bool => $entry->available_at->equalTo($availableAt)))->toBeTrue();
});

test('only the ready photos with the bib confirmed count', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    $counted = saleBibPhotos($enrollment, '612')->first();
    $hidden = saleBibPhotos($enrollment, '612')->first();
    $hidden->forceFill(['status' => PhotoStatus::Hidden])->save();
    $suggested = Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]);
    BibDetection::factory()->for($suggested)->suggested()->create(['bib_number' => '612']);
    saleBibPhotos($enrollment, '1534');
    $otherEvent = saleEvent();
    saleBibPhotos(salePhotographer($otherEvent), '612');
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    closeUpload($event);

    settlePackage($order->items()->sole());

    expect($order->items()->sole()->snapshots()->pluck('photo_id')->all())->toBe([$counted->id]);
});

test('a photo with two runners counts in the package of each one', function () {
    $event = saleEvent();
    $photo = saleBibPhotos(salePhotographer($event), '612')->first();
    BibDetection::factory()->for($photo)->create(['bib_number' => '1534']);
    $first = salePaidOrder($event, ['612']);
    $second = salePaidOrder($event, ['1534']);
    recordSale($first);
    recordSale($second);
    closeUpload($event);

    $this->artisan('sales:settle')->assertSuccessful();

    expect($first->items()->sole()->snapshots()->pluck('photo_id')->all())->toBe([$photo->id])
        ->and($second->items()->sole()->snapshots()->pluck('photo_id')->all())->toBe([$photo->id])
        ->and(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->whereNotNull('beneficiary_id')->count())->toBe(2);
});

test('a package by face counts the photos of the face and of the bib the person got later', function () {
    $event = saleEvent();
    $a = salePhotographer($event);
    $b = salePhotographer($event);
    $person = FacePerson::factory()->for($event)->create();
    $faces = collect([$a, $a, $b])->map(fn (EventPhotographer $enrollment): Photo => tap(
        Photo::factory()->uploadedBy($enrollment)->ready()->create(['faces_indexed_at' => now()]),
        fn (Photo $photo) => FaceDetection::factory()->for($photo)->create(['face_person_id' => $person->id]),
    ));
    $order = salePaidOrder($event, [$person]);
    recordSale($order);

    // La identificación por cara le da después su dorsal (1.11c).
    $person->forceFill(['bib_number' => '77'])->save();
    $byBib = saleBibPhotos($b, '77')->first();
    closeUpload($event);
    settlePackage($order->items()->sole());

    $item = $order->items()->sole();

    expect(Entitlement::query()->sole()->face_person_id)->toBe($person->id)
        ->and($item->snapshots()->pluck('photo_id')->all())->toEqualCanonicalizing([...$faces->pluck('id'), $byBib->id])
        ->and(ledgerOf($item)["photographer:{$a->user_id}"])->toBe(ledgerOf($item)["photographer:{$b->user_id}"]);
});

test('a package bought after the upload closed is split at the payment', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    saleBibPhotos($enrollment, '612', 2);
    closeUpload($event);
    $order = salePaidOrder($event, ['612']);

    recordSale($order);

    $item = $order->items()->sole();

    expect($item->fresh()->settled_at)->not->toBeNull()
        ->and($item->snapshots()->count())->toBe(2)
        ->and(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->sole()->beneficiary_id)->toBe($enrollment->user_id);
});

test('a package waits while the event still processes photos', function (array $state, array $event) {
    $sale = saleEvent();
    $enrollment = salePhotographer($sale);
    saleBibPhotos($enrollment, '612');
    Photo::factory()->uploadedBy($enrollment)->create($state);
    $sale->forceFill($event)->save();
    $order = salePaidOrder($sale, ['612']);
    recordSale($order);
    closeUpload($sale);

    $this->artisan('sales:settle')->assertSuccessful();

    expect($order->items()->sole()->fresh()->settled_at)->toBeNull()
        ->and(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->sole()->beneficiary_id)->toBeNull();

    // Un job atascado no retiene el dinero: pasado el máximo, se reparte.
    closeUpload($sale, SettlePackage::MAX_WAIT_HOURS + 1);
    $this->artisan('sales:settle')->assertSuccessful();

    expect($order->items()->sole()->fresh()->settled_at)->not->toBeNull();
})->with([
    'a photo still uploaded' => [['status' => PhotoStatus::Uploaded], []],
    'a photo still processed' => [['status' => PhotoStatus::Processed], []],
    'a ready photo without its faces' => [['status' => PhotoStatus::Ready], []],
    'the identification by face pending' => [['status' => PhotoStatus::Failed], ['bibs_identification_requested_at' => now(), 'bibs_identified_at' => now()->subMinute()]],
]);

test('a ready photo without its faces does not hold the package once the event deleted its faces', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    saleBibPhotos($enrollment, '612');
    Photo::factory()->uploadedBy($enrollment)->ready()->create();
    $event->forceFill(['faces_deleted_at' => now()])->save();
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    closeUpload($event);

    $this->artisan('sales:settle')->assertSuccessful();

    expect($order->items()->sole()->fresh()->settled_at)->not->toBeNull();
});

test('a package that reaches the split without photos gives the photographers part to the platform and logs it', function () {
    // No debería pasar: el paquete se vende con fotos y las conserva (1.15c).
    Log::spy();
    $event = saleEvent();
    saleBibPhotos(salePhotographer($event), '1534');
    $order = salePaidOrder($event, ['612'], gatewayFee: 1000, packagePrice: 40000);
    recordSale($order);
    closeUpload($event);

    $this->artisan('sales:settle')->assertSuccessful();

    $item = $order->items()->sole();

    expect($item->fresh()->settled_at)->not->toBeNull()
        ->and($item->snapshots()->exists())->toBeFalse()
        ->and(ledgerOf($item))->toBe(['platform:' => 5850 + 31200, "organizer:{$event->organizer_id}" => 1950]);

    Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context) => $context === ['order_item' => $item->id]);
});

test('a package keeps the photos it covered when the order was confirmed, even if the bib is corrected later', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    $photo = saleBibPhotos($enrollment, '612')->sole();
    $order = salePaidOrder($event, ['612']);
    $item = $order->items()->sole();
    $item->photos()->attach($photo);

    // El organizador corrige el dorsal antes de que se pague.
    $photo->bibDetections()->update(['status' => BibDetectionStatus::Rejected]);
    recordSale($order);

    expect(PackagePhotos::of($item->entitlement()->sole())->pluck('id')->all())->toBe([$photo->id]);

    closeUpload($event);
    settlePackage($item);

    expect($item->snapshots()->pluck('photo_id')->all())->toBe([$photo->id])
        ->and(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->sole()->beneficiary_id)->toBe($enrollment->user_id);
});

test('settling a package twice changes nothing, and the photos that come later do not change the split', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    saleBibPhotos($enrollment, '612');
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    closeUpload($event);
    $item = $order->items()->sole();

    settlePackage($item);
    $ledger = ledgerOf($item);
    saleBibPhotos(salePhotographer($event), '612');
    settlePackage($item);
    $this->artisan('sales:settle')->assertSuccessful();

    expect(ledgerOf($item))->toBe($ledger)
        ->and($item->snapshots()->count())->toBe(1);
});

test('a package of an order that is not paid is not settled', function () {
    $event = saleEvent();
    saleBibPhotos(salePhotographer($event), '612');
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    $order->forceFill(['status' => OrderStatus::Refunded])->save();
    closeUpload($event);

    $this->artisan('sales:settle')->assertSuccessful();

    expect($order->items()->sole()->fresh()->settled_at)->toBeNull();
});

test('the command records a paid order whose job was lost', function () {
    $event = saleEvent();
    $order = salePaidOrder($event, [saleBibPhotos(salePhotographer($event), '612')->first()]);
    $recent = salePaidOrder($event, ['612']);
    $order->forceFill(['paid_at' => now()->subMinutes(15)])->save();

    $this->artisan('sales:settle')->assertSuccessful();

    expect(Entitlement::query()->pluck('order_item_id')->all())->toBe([$order->items()->sole()->id])
        ->and($recent->items()->sole()->entitlement()->exists())->toBeFalse();
});

test('paying an order records the gateway fee, its rights and its split', function () {
    $event = saleEvent();
    $photo = saleBibPhotos(salePhotographer($event), '612')->first();
    $order = Order::factory()->for($event)->create(['subtotal' => 12000]);
    $order->items()->create(['type' => OrderItemType::Photo, 'photo_id' => $photo->id, 'price' => 12000]);
    $payment = Payment::factory()->for($order)->create(['amount' => 12000, 'gateway' => 'fake']);

    app(ApplyPaymentUpdate::class)->handle('fake', new PaymentUpdate(
        reference: $payment->reference,
        transactionId: 'tx-1',
        status: PaymentStatus::Approved,
        amountInCents: 1_200_000,
        currency: 'COP',
        method: 'NEQUI',
        payload: [],
    ));

    expect($order->fresh()->gateway_fee)->toBe(Revenue::gatewayFee(12000))
        ->and(Entitlement::query()->sole()->photo_id)->toBe($photo->id)
        ->and((int) LedgerEntry::query()->sum('amount'))->toBe(12000 - Revenue::gatewayFee(12000));
});

test('the command is scheduled', function () {
    $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains($event->command ?? '', 'sales:settle'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('*/10 * * * *');
});

test('the ledger keeps no assigned part of a package without photographers', function () {
    // Un paquete cuya parte de los fotógrafos es cero no tiene qué repartir.
    $event = saleEvent(['platform_fee_bps' => 9500, 'organizer_fee_bps' => 500]);
    saleBibPhotos(salePhotographer($event), '612');
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    closeUpload($event);

    settlePackage($order->items()->sole());

    expect(LedgerEntry::query()->where('beneficiary_type', BeneficiaryType::Photographer)->exists())->toBeFalse()
        ->and($order->items()->sole()->fresh()->settled_at)->not->toBeNull();
});

test('a confirmed bib that is rejected later no longer counts at the close', function () {
    $event = saleEvent();
    $enrollment = salePhotographer($event);
    $kept = saleBibPhotos($enrollment, '612')->first();
    $rejected = saleBibPhotos($enrollment, '612')->first();
    $order = salePaidOrder($event, ['612']);
    recordSale($order);
    $rejected->bibDetections()->update(['status' => BibDetectionStatus::Rejected]);
    closeUpload($event);

    settlePackage($order->items()->sole());

    expect($order->items()->sole()->snapshots()->pluck('photo_id')->all())->toBe([$kept->id]);
});
