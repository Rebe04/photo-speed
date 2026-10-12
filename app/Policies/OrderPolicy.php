<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoAccess;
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

    /**
     * Desde la orden pagada se descargan sus fotos, también sin sesión en el
     * navegador que la creó (1.16): solo lo que se pagó en ella.
     */
    public function downloadPhoto(?User $user, Order $order, Photo $photo): Response
    {
        if ($this->view($user, $order)->denied() || $order->status !== OrderStatus::Paid) {
            return Response::denyAsNotFound();
        }

        return PhotoAccess::of($order->entitlements)->whereKey($photo->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
