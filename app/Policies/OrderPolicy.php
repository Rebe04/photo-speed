<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoAccess;
use Illuminate\Auth\Access\Response;

/**
 * Una orden la ve la cuenta que la compró o, sin sesión, quien la creó en
 * este navegador (1.13). Para los demás no existe, salvo para el admin en
 * Ventas, con todo el detalle (1.18b, §12 decisión 22).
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
     * El retracto (1.19c): lo pide quien puede verla. Si todavía se puede,
     * lo decide WithdrawOrder.
     */
    public function withdraw(?User $user, Order $order): Response
    {
        return $this->view($user, $order);
    }

    /**
     * Ventas por evento y el detalle de cada orden, con su comprador: solo
     * el admin (1.18b). Ni el organizador ni los fotógrafos ven quién compró.
     */
    public function viewSales(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    /**
     * Registrar una orden pagada fuera de la pasarela (PlaceManualOrder):
     * solo el superadmin, porque el dinero le llegó a él.
     */
    public function placeManual(User $user): bool
    {
        return $user->isSuperAdmin();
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
