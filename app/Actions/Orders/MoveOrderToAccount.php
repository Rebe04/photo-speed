<?php

namespace App\Actions\Orders;

use App\Models\Entitlement;
use App\Models\Order;
use App\Models\User;
use App\Notifications\PurchaseReady;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pasar una compra a la cuenta que ya existe (tarea 1.45). En el checkout,
 * un correo mal escrito crea una cuenta nueva (ResolveBuyer); si el correo
 * correcto ya tenía cuenta, ChangeBuyerEmail no sirve, porque dos cuentas no
 * comparten correo. Solo el superadmin, solo esta orden y solo desde una
 * cuenta que nunca verificó su correo (OrderPolicy::moveToAccount).
 *
 * La orden y sus derechos de descarga pasan a la otra cuenta; el correo con
 * que se compró (buyer_email) se conserva. La cuenta de antes queda como
 * estaba. Le llega el correo de compra a la cuenta nueva, y queda en el log
 * quién la pasó, de cuál cuenta a cuál.
 */
class MoveOrderToAccount
{
    public function handle(Order $order, User $account, User $admin): void
    {
        $from = $order->buyer;

        DB::transaction(function () use ($order, $from, $account): void {
            // Solo si sigue siendo de la misma cuenta: dos clics no la mueven dos veces.
            $moved = Order::query()
                ->whereKey($order->id)
                ->where('buyer_id', $from->id)
                ->update(['buyer_id' => $account->id]);

            if ($moved === 0) {
                throw new RuntimeException('The order no longer belongs to the account it was moved from.');
            }

            Entitlement::query()
                ->whereIn('order_item_id', $order->items()->select('id'))
                ->update(['buyer_id' => $account->id]);
        });

        $order->refresh();

        Log::notice('Super admin moved an order to an existing account.', [
            'admin_id' => $admin->id,
            'order_id' => $order->id,
            'from_user_id' => $from->id,
            'to_user_id' => $account->id,
        ]);

        $account->notify(new PurchaseReady($order));
    }
}
