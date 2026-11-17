<?php

namespace App\Actions\Payouts;

use App\Actions\Sales\SettlePackage;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Liquidar ahora» (docs/ESPECIFICACION.md §3.4): el superadmin deja
 * disponible ya, sin esperar la retención, todo lo pendiente de un evento
 * cuya subida venció. Después se prepara y registra cada liquidación como
 * siempre. Si luego hay un retracto, la plataforma asume lo ya pagado
 * (WithdrawOrder).
 *
 * Solo con la subida cerrada: los paquetes se reparten al cerrarla, y con
 * ella abierta otra foto cambiaría el reparto de lo ya liquidado. Los
 * paquetes que `sales:settle` todavía no repartió se reparten aquí, si las
 * fotos del evento terminaron de procesarse.
 */
class ReleaseEventBalances
{
    public function __construct(private readonly SettlePackage $settle) {}

    /**
     * @return array{entries: int, amount: int} las partes liberadas y su suma, sin las de la plataforma
     *
     * @throws ValidationException si la subida sigue abierta o falta repartir algo
     */
    public function handle(Event $event, User $admin): array
    {
        $event->loadMissing('rules');
        $closesAt = $event->uploadClosesAt();

        if ($closesAt === null || $closesAt->isFuture()) {
            throw ValidationException::withMessages(['release' => __('The upload of this event is still open. You can settle it when it closes.')]);
        }

        if ($this->unrecordedOrders($event)) {
            throw ValidationException::withMessages(['release' => __('Some sales of this event are still being recorded. Try again in a few minutes.')]);
        }

        $packages = $this->unsettledPackages($event)->get();

        if ($packages->isNotEmpty()) {
            if (! $this->settle->eventReady($event)) {
                throw ValidationException::withMessages(['release' => __('The photos of this event are still being processed, so the packages are not split yet. Try again in a few minutes.')]);
            }

            $packages->each(fn (OrderItem $item) => $this->settle->handle($item));
        }

        return DB::transaction(function () use ($event, $admin): array {
            $entries = self::pending($event)->lockForUpdate()->get();

            if ($entries->isEmpty()) {
                throw ValidationException::withMessages(['release' => __('This event has nothing pending to settle.')]);
            }

            LedgerEntry::query()->whereKey($entries->modelKeys())->update([
                'status' => LedgerEntryStatus::Available,
                'available_at' => now(),
                'updated_at' => now(),
            ]);

            $released = $entries->whereNotNull('beneficiary_id');
            $amount = (int) $released->sum('amount');

            Log::notice('Super admin released the balances of an event early.', [
                'admin_id' => $admin->id,
                'event_id' => $event->id,
                'entries' => $released->count(),
                'amount' => $amount,
            ]);

            return ['entries' => $released->count(), 'amount' => $amount];
        });
    }

    /**
     * Las partes del evento que esperan su retención.
     *
     * @return Builder<LedgerEntry>
     */
    public static function pending(Event $event): Builder
    {
        return LedgerEntry::query()
            ->where('status', LedgerEntryStatus::Pending)
            ->whereHas('orderItem.order', fn (Builder $order) => $order->whereBelongsTo($event));
    }

    /**
     * @return Builder<OrderItem>
     */
    private function unsettledPackages(Event $event): Builder
    {
        return OrderItem::query()
            ->where('type', OrderItemType::Package)
            ->whereNull('settled_at')
            ->whereHas('entitlement')
            ->whereHas('order', fn (Builder $order) => $order->whereBelongsTo($event)->where('status', OrderStatus::Paid));
    }

    private function unrecordedOrders(Event $event): bool
    {
        return Order::query()
            ->whereBelongsTo($event)
            ->where('status', OrderStatus::Paid)
            ->whereHas('items', fn (Builder $items) => $items->whereDoesntHave('entitlement'))
            ->exists();
    }
}
