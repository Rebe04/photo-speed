<?php

namespace App\Actions\Sales;

use App\Actions\Payouts\ReleaseEventBalances;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\SalesOpening;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payout;
use App\Models\User;
use App\Support\BibNumber;
use App\Support\EventSales;
use Illuminate\Database\Eloquent\Builder;

/**
 * Props de resources/js/pages/admin/sales/event.tsx (tarea 1.18b): las
 * cifras de un evento y sus órdenes pagadas con su comprador, la más
 * reciente primero. Se buscan por correo o nombre del comprador, por número
 * de orden o por dorsal de un paquete.
 */
class GetEventOrders
{
    public const int PER_PAGE = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, string $search, User $admin): array
    {
        $event->loadMissing('organizer:id,name', 'organizer.organizerProfile:id,user_id,organization_name');
        $totals = Event::query()->whereKey($event->id)->select('events.id');
        EventSales::join($totals);

        $orders = Order::query()
            ->whereBelongsTo($event)
            ->where('status', OrderStatus::Paid)
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            ->with('buyer:id,name,email')
            ->withCount([
                'items as photos_count' => fn (Builder $items) => $items->where('type', OrderItemType::Photo),
                'items as packages_count' => fn (Builder $items) => $items->where('type', OrderItemType::Package),
            ])
            ->withExists(['payments as refund_due' => fn (Builder $payments) => $payments->whereNotNull('refund_due_at')->whereNull('refunded_at')])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'event' => GetSalesEvents::summary($event),
            'sales' => EventSales::row($totals->first() ?? (object) []),
            'search' => $search,
            'release' => $this->release($event, $admin),
            // Subir fotos a nombre de un fotógrafo (1.38), solo el superadmin.
            'canUploadPhotos' => $admin->can('uploadPhotosFor', [$event]),
            // «Abrir ventas» (1.33), la misma tarjeta del organizador.
            'salesOpening' => [
                'mode' => $event->salesOpening()->value,
                'opensAt' => $event->salesOpensAt()?->toIso8601String(),
                'opened' => $event->salesOpening() !== SalesOpening::Immediate && $event->salesOpen(),
                'canOpen' => $admin->can('openSales', $event),
            ],
            'orders' => array_values(array_map(fn (Order $order): array => [
                'id' => $order->id,
                'buyer' => ['name' => $order->buyer->name, 'email' => $order->buyer->email],
                'paidAt' => $order->paid_at?->toIso8601String(),
                'subtotal' => $order->subtotal,
                'photos' => (int) $order->getAttribute('photos_count'),
                'packages' => (int) $order->getAttribute('packages_count'),
                'refundDue' => (bool) $order->getAttribute('refund_due'),
            ], $orders->items())),
            'pagination' => [
                'currentPage' => $orders->currentPage(),
                'lastPage' => $orders->lastPage(),
                'prevUrl' => $orders->previousPageUrl(),
                'nextUrl' => $orders->nextPageUrl(),
            ],
        ];
    }

    /**
     * «Liquidar ahora» (ReleaseEventBalances): solo para el superadmin, con
     * lo pendiente de fotógrafos y organizador y si la subida ya cerró.
     *
     * @return array{uploadClosed: bool, pending: int}|null
     */
    private function release(Event $event, User $admin): ?array
    {
        if (! $admin->can('releaseEvent', Payout::class)) {
            return null;
        }

        $closesAt = $event->loadMissing('rules')->uploadClosesAt();

        return [
            'uploadClosed' => $closesAt !== null && $closesAt->isPast(),
            'pending' => (int) ReleaseEventBalances::pending($event)->whereNotNull('beneficiary_id')->sum('amount'),
        ];
    }

    /**
     * Un número es la orden o el dorsal de un paquete; lo demás, el correo o
     * el nombre del comprador.
     *
     * @param  Builder<Order>  $query
     */
    private function search(Builder $query, string $search): void
    {
        if (ctype_digit($search)) {
            $bib = BibNumber::normalize($search);

            $query->where(fn (Builder $query) => $query
                ->whereKey((int) $search)
                ->when($bib !== null, fn (Builder $query) => $query->orWhereHas('items', fn (Builder $items) => $items->where('bib_number', $bib))));

            return;
        }

        $like = '%'.addcslashes(mb_strtolower($search), '\\%_').'%';

        $query->where(fn (Builder $query) => $query
            ->whereRaw('lower(buyer_email) like ?', [$like])
            ->orWhereHas('buyer', fn (Builder $buyer) => $buyer->whereRaw('lower(email) like ?', [$like])->orWhereRaw('lower(name) like ?', [$like])));
    }
}
