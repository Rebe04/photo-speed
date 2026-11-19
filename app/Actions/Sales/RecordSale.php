<?php

namespace App\Actions\Sales;

use App\Enums\BeneficiaryType;
use App\Enums\CouponFunding;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Notifications\PurchaseReady;
use App\Support\Revenue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lo que sale de una orden pagada (docs/ESPECIFICACION.md §3.2 y §4.3,
 * tarea 1.15): el derecho de descarga de cada ítem y su reparto en el libro
 * contable.
 *
 * - La comisión de la pasarela de la orden se reparte entre sus ítems según
 *   lo que se cobró por cada uno y se descuenta antes del reparto (§12,
 *   decisión 2).
 * - Con un cupón (§3.5, 1.27), cada ítem tiene su parte del descuento. El
 *   compartido especial reparte como siempre lo que se cobró; con el de la
 *   plataforma, el organizador y los fotógrafos cobran como a precio
 *   completo y la parte de la plataforma puede quedar en negativo.
 * - Cada parte queda disponible a los días de retención o al vencer el
 *   retracto, lo que pase último (§3.4 y §9).
 * - Las comisiones de la plataforma y del organizador son las del evento al
 *   pagar: quedan fijas en el libro aunque el organizador cambie la suya.
 * - Foto suelta: el resto es del dueño de la foto.
 * - Paquete: el resto queda sin asignar hasta que se reparte entre sus
 *   fotógrafos al cerrar la subida (SettlePackage). Si ya cerró, se reparte
 *   de una vez.
 * - Al comprador le llega el correo con el enlace a sus fotos (1.16).
 *
 * Corre las veces que sea: un ítem que ya tiene su derecho no se toca.
 */
class RecordSale
{
    public function __construct(private SettlePackage $settle) {}

    public function handle(Order $order): void
    {
        $packages = DB::transaction(function () use ($order): array {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== OrderStatus::Paid) {
                return [];
            }

            $order->load(['items.photo', 'items.entitlement', 'event.rules', 'coupon']);
            $event = $order->event;
            $charged = $order->items->mapWithKeys(fn (OrderItem $item): array => [$item->id => $item->charged()])->all();
            $fees = Revenue::allocateFee($charged, $order->gateway_fee ?? Revenue::gatewayFee($order->subtotal));
            // Con un cupón de la plataforma, el organizador y los fotógrafos
            // cobran como a precio completo: con la comisión que la pasarela
            // habría cobrado sin el descuento (§3.5).
            $platformFunded = $order->discount > 0 && $order->coupon?->funding === CouponFunding::Platform;
            $prices = $order->items->pluck('price', 'id')->all();
            $fullFees = $platformFunded ? Revenue::allocateFee($prices, Revenue::gatewayFee(array_sum($prices))) : [];
            // Disponible a los días de retención, pero nunca antes de que
            // venza el retracto: una orden deshecha anula sus partes (1.19c).
            $availableAt = ($order->paid_at ?? now())->addDays(PlatformSetting::current()->balance_hold_days)->max($order->withdrawalEndsAt());
            $packages = [];
            $new = $order->items->whereNull('entitlement');

            foreach ($new as $item) {
                $entitlement = $item->entitlement()->create([
                    'buyer_id' => $order->buyer_id,
                    'buyer_email' => $order->buyer_email,
                    'event_id' => $order->event_id,
                    'type' => $item->type,
                    'photo_id' => $item->photo_id,
                    'bib_number' => $item->bib_number,
                    'face_person_id' => $item->face_person_id,
                ]);

                // Las fotos que el paquete cubría al confirmar la orden: el
                // comprador las conserva (§3.3, 1.15c).
                $entitlement->photos()->attach($item->photos()->pluck('photos.id'));

                $organizerBps = $event->rules->organizer_fee_bps ?? 0;
                // Sin cupón o con el compartido, el reparto de siempre sobre
                // lo que se cobró; con el de la plataforma, ella pone el
                // descuento (§3.5).
                $split = $platformFunded
                    ? Revenue::splitPlatformFunded($item->price, $fullFees[$item->id], $item->charged(), $fees[$item->id], $event->platformFeeBps(), $organizerBps)
                    : Revenue::split($item->charged(), $fees[$item->id], $event->platformFeeBps(), $organizerBps);
                $photo = $item->type === OrderItemType::Photo;

                $this->record($item, BeneficiaryType::Platform, null, $split['platform'], $availableAt);
                $this->record($item, BeneficiaryType::Organizer, $event->organizer_id, $split['organizer'], $availableAt);
                $this->record($item, BeneficiaryType::Photographer, $photo ? $item->photo?->photographer_id : null, $split['photographers'], $availableAt);

                if (! $photo) {
                    $packages[] = $item;
                }
            }

            // El correo con el enlace a sus fotos, una vez por orden: sale
            // al confirmarse la transacción que creó sus derechos (1.16).
            if ($new->isNotEmpty()) {
                $order->buyer->notify(new PurchaseReady($order));
            }

            return $packages;
        });

        if ($packages !== [] && $this->settle->eventReady($order->event()->with('rules')->firstOrFail())) {
            foreach ($packages as $item) {
                $this->settle->handle($item);
            }
        }
    }

    /**
     * Una parte, si es de algo: un organizador con 0 % no tiene fila.
     */
    private function record(OrderItem $item, BeneficiaryType $type, ?int $beneficiaryId, int $amount, CarbonImmutable $availableAt): void
    {
        if ($amount === 0) {
            return;
        }

        $item->ledgerEntries()->create([
            'beneficiary_type' => $type,
            'beneficiary_id' => $beneficiaryId,
            'amount' => $amount,
            'status' => LedgerEntryStatus::Pending,
            'available_at' => $availableAt,
        ]);
    }
}
