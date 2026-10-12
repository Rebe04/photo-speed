<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Una orden la ve la cuenta que la compró o, sin sesión, quien la creó en
 * este navegador (1.13). Para los demás no existe.
 */
class OrderPolicy
{
    /** Clave de la sesión con las órdenes que se crearon en ella. */
    public const string SESSION_KEY = 'orders.created';

    public function view(?User $user, Order $order): Response
    {
        $created = (array) session(self::SESSION_KEY, []);

        return $user?->id === $order->buyer_id || in_array($order->id, $created, true)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
