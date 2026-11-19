<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\User;
use App\Notifications\PurchaseReady;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Reenviar el correo de compra desde Ventas (tarea 1.26): el mismo de
 * RecordSale, con un enlace nuevo para entrar a «Mis compras», al correo que
 * tiene hoy la cuenta. Uno por orden por minuto, para que un doble clic no
 * mande dos. Queda en el log con el admin que lo hizo.
 */
class ResendPurchaseEmail
{
    /**
     * @return bool falso si se reenvió hace muy poco
     */
    public function handle(Order $order, User $admin): bool
    {
        $sent = RateLimiter::attempt("purchase-email:{$order->id}", 1, function () use ($order): void {
            $order->buyer->notify(new PurchaseReady($order));
        }, 60);

        if ($sent) {
            Log::info('Admin resent the purchase email.', ['admin_id' => $admin->id, 'order_id' => $order->id, 'user_id' => $order->buyer_id]);
        }

        return $sent;
    }
}
