<?php

namespace App\Actions\Sales;

use App\Actions\Purchases\GetPurchase;
use App\Actions\Refunds\GetSurplusPayments;
use App\Enums\DownloadSource;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Photo;
use App\Models\PhotoDownloadEvent;
use App\Models\User;
use App\Support\BibNumber;
use App\Support\LedgerBalances;
use App\Support\PhotoThumb;
use App\Support\PublicPhoto;

/**
 * Props de resources/js/pages/admin/sales/order.tsx (tarea 1.18b): una
 * orden con todo el detalle, para tener control si algo pasa (§12, decisión
 * 22). El comprador, cada ítem con sus fotos (las que cubría el paquete al
 * confirmarla y su reparto, si ya se hizo), las partes del libro de cada
 * ítem y los intentos de pago, con las devoluciones de los sobrantes. Si
 * el comprador la deshizo (retracto, 1.19c), cuándo: sus partes ya no están.
 */
class GetAdminOrder
{
    public function __construct(private GetPurchase $purchase) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Order $order, User $admin): array
    {
        $order->load([
            'buyer:id,name,email,email_verified_at,phone',
            'event:id,name,slug,event_date,city,organizer_id',
            'event.rules:id,event_id,bib_digits',
            'event.organizer:id,name',
            'event.organizer.organizerProfile:id,user_id,organization_name',
            'items' => fn ($items) => $items->orderBy('id'),
            'items.photo.photographer.photographerProfile',
            'items.photos' => fn ($photos) => $photos->orderBy('photos.taken_at')->orderBy('photos.id'),
            'items.photos.photographer.photographerProfile',
            'items.facePerson:id,bib_number',
            'items.snapshots.photo:id,photographer_id',
            'items.snapshots.photo.photographer.photographerProfile',
            'items.ledgerEntries' => fn ($entries) => $entries->orderBy('id'),
            'items.ledgerEntries.beneficiary:id,name',
            'payments' => fn ($payments) => $payments->orderBy('id'),
            'payments.refunder:id,name',
            'coupon:id,code,funding,campaign',
        ]);
        $order->payments->each->setRelation('order', $order);

        return [
            'event' => GetSalesEvents::summary($order->event),
            'order' => [
                'id' => $order->id,
                'status' => $order->status->value,
                'subtotal' => $order->subtotal,
                // El cupón (§3.5, 1.27): el total ya lo tiene restado.
                'discount' => $order->discount,
                'coupon' => $order->coupon === null ? null : [
                    'code' => $order->coupon->code,
                    'funding' => $order->coupon->funding->label(),
                    'campaign' => $order->coupon->campaign,
                ],
                'gatewayFee' => $order->gateway_fee,
                'gatewayReference' => $order->gateway_reference,
                'createdAt' => $order->created_at?->toIso8601String(),
                'paidAt' => $order->paid_at?->toIso8601String(),
                'withdrawnAt' => $order->withdrawn_at?->toIso8601String(),
            ],
            'buyer' => [
                'id' => $order->buyer->id,
                'name' => $order->buyer->name,
                'email' => $order->buyer->email,
                // El correo con que se compró, si la cuenta lo cambió después.
                'orderEmail' => $order->buyer_email,
                'emailVerified' => $order->buyer->hasVerifiedEmail(),
                'phone' => $order->buyer->phone,
            ],
            // Soporte de la orden (1.26, OrderSupportController).
            'support' => [
                'canResendPurchase' => $admin->can('resendPurchase', $order),
                'canChangeEmail' => $admin->can('changeBuyerEmail', $order),
            ],
            'items' => $order->items->map(fn (OrderItem $item): array => $this->item($item, $order->event->name, $order->event->rules?->bib_digits))->values()->all(),
            'delivery' => $this->delivery($order),
            'downloads' => $this->downloads($order),
            'payments' => $order->payments->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'reference' => $payment->reference,
                'transactionId' => $payment->transaction_id,
                'status' => $payment->status->value,
                'method' => $payment->method,
                'amount' => $payment->amount,
                'createdAt' => $payment->created_at?->toIso8601String(),
                // El que pagó la orden: los demás aprobados son sobrantes.
                'paidOrder' => $payment->transaction_id !== null && $payment->transaction_id === $order->gateway_reference,
                'surplus' => $payment->refund_due_at === null ? null : [
                    ...GetSurplusPayments::present($payment),
                    'canRefund' => $admin->can('refund', $payment),
                ],
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(OrderItem $item, string $eventName, ?int $bibDigits): array
    {
        $photo = fn (Photo $photo): array => [
            'id' => $photo->id,
            'thumb' => PhotoThumb::of($photo),
            'name' => $photo->original_name,
            'photographer' => self::author($photo),
            // En grande, con marca de agua: verla no cuenta como descarga (1.30).
            'view' => PublicPhoto::viewOf($photo, $eventName),
        ];

        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'price' => $item->price,
            'discount' => $item->discount,
            'photo' => $item->type === OrderItemType::Photo && $item->photo !== null ? $photo($item->photo) : null,
            // Como se imprime en el evento («005», 1.34); solo se muestra.
            'bib' => $item->bib_number === null ? null : BibNumber::pad((int) $item->bib_number, $bibDigits),
            'person' => $item->facePerson === null ? null : [
                'id' => $item->facePerson->id,
                'bib' => $item->facePerson->bib_number === null ? null : BibNumber::pad((int) $item->facePerson->bib_number, $bibDigits),
            ],
            'coveredPhotos' => $item->photos->map($photo)->values()->all(),
            'settledAt' => $item->settled_at?->toIso8601String(),
            // El reparto del paquete: cuántas fotos aportó cada fotógrafo.
            'snapshot' => $item->snapshots
                ->groupBy('photographer_id')
                ->map(fn ($snapshots): array => ['photographer' => self::author($snapshots->first()->photo), 'photos' => $snapshots->count()])
                ->sortByDesc('photos')
                ->values()
                ->all(),
            'entries' => $item->ledgerEntries->map(fn (LedgerEntry $entry): array => [
                'id' => $entry->id,
                'role' => $entry->beneficiary_type->value,
                'beneficiary' => $entry->beneficiary === null ? null : ['id' => $entry->beneficiary->id, 'name' => $entry->beneficiary->name],
                'amount' => $entry->amount,
                'state' => LedgerBalances::state($entry),
                'availableAt' => $entry->available_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /**
     * Las fotos que el comprador puede descargar hoy de la orden pagada, para
     * entregárselas por otro medio, como WhatsApp (1.30). Son las de su
     * página de la orden (GetOrder), no las que cubría el paquete al
     * confirmarla: un paquete sigue sumando fotos hasta que cierra la
     * subida. Mientras la cola crea sus derechos, `ready` es falso.
     *
     * @return array{ready: bool, photos: list<array<string, mixed>>}|null
     */
    private function delivery(Order $order): ?array
    {
        if ($order->status !== OrderStatus::Paid) {
            return null;
        }

        $entitlements = $order->entitlements()->get();

        return [
            'ready' => $entitlements->count() === $order->items->count(),
            'photos' => $this->purchase->handle($entitlements, fn (Photo $photo): string => route('admin.orders.photos.download', [$order, $photo]))['photos'],
        ];
    }

    /**
     * Qué descargó el comprador de la orden y cuándo, para saber si le
     * llegaron las fotos. `last` es su última descarga, con el dispositivo;
     * las del admin o el organizador al entregarlas no cuentan. De cada foto
     * descargada, en `photos` por su id:
     * - `buyer`: la bajó el comprador; `at` es la última vez y `count` cuántas.
     * - `staff`: solo la bajó el admin o el organizador para entregarla.
     * - `legacy`: se bajó antes de guardar cada descarga (solo se sabe la
     *   primera, por el retracto, y no quién ni desde dónde).
     * Una foto sin descargar no está en `photos`.
     *
     * @return array{last: array<string, string|null>|null, legacyFirstAt: string|null, downloadedPhotos: int, photos: array<int, array{status: string, at: string, count: int}>}
     */
    private function downloads(Order $order): array
    {
        $events = $order->downloadEvents()->orderBy('created_at')->orderBy('id')->get();
        $first = $order->downloads()->get(['photo_id', 'created_at']);
        $isStaff = fn (PhotoDownloadEvent $event): bool => $event->source === DownloadSource::Staff;

        $photos = [];

        foreach ($first as $download) {
            $photos[$download->photo_id] = ['status' => 'legacy', 'at' => $download->created_at->toIso8601String(), 'count' => 0];
        }

        foreach ($events->groupBy('photo_id') as $photoId => $photoEvents) {
            $byBuyer = $photoEvents->reject($isStaff);
            $shown = $byBuyer->isNotEmpty() ? $byBuyer : $photoEvents;

            $photos[(int) $photoId] = [
                'status' => $byBuyer->isNotEmpty() ? 'buyer' : 'staff',
                'at' => $shown->last()->created_at->toIso8601String(),
                'count' => $shown->count(),
            ];
        }

        $last = $events->reject($isStaff)->last();

        return [
            'last' => $last === null ? null : [
                'at' => $last->created_at->toIso8601String(),
                'source' => $last->source->value,
                'device' => $last->device,
                'os' => $last->os,
                'browser' => $last->browser,
                'app' => $last->app,
            ],
            'legacyFirstAt' => $events->isEmpty() ? $first->min('created_at')?->toIso8601String() : null,
            'downloadedPhotos' => collect($photos)->where('status', '!=', 'staff')->count(),
            'photos' => $photos,
        ];
    }

    private static function author(Photo $photo): string
    {
        return $photo->photographer->photographerProfile->display_name ?? $photo->photographer->name;
    }
}
