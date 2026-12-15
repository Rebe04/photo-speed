<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use App\Support\GuestOrders;
use App\Support\OrganizerOrders;
use App\Support\PhotoAccess;
use Illuminate\Auth\Access\Response;

/**
 * Una orden la ve la cuenta que la compró o, sin sesión, quien la creó en
 * este navegador (1.13, 1.26: GuestOrders). Para los demás no existe, salvo
 * para el admin en Ventas, con todo el detalle (1.18b, §12 decisión 22).
 */
class OrderPolicy
{
    /** Clave de la sesión con las órdenes que se crearon en ella. */
    public const string SESSION_KEY = GuestOrders::SESSION_KEY;

    public function view(?User $user, Order $order): Response
    {
        return $user?->id === $order->buyer_id || GuestOrders::has(request(), $order)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Reenviar el correo de compra desde Ventas (1.26): cualquier admin, a la
     * orden pagada, al correo que tiene hoy la cuenta.
     */
    public function resendPurchase(User $user, Order $order): bool
    {
        return $user->hasRole(Role::Admin) && $order->status === OrderStatus::Paid;
    }

    /**
     * Corregir el correo del comprador (1.26): solo el superadmin, y solo si
     * la cuenta nunca lo verificó. Un correo verificado ya le llega, y
     * cambiarlo le entregaría la cuenta a otra persona.
     */
    public function changeBuyerEmail(User $user, Order $order): bool
    {
        return $user->isSuperAdmin()
            && $order->status === OrderStatus::Paid
            && ! $order->buyer->hasVerifiedEmail();
    }

    /**
     * Pasar la compra a la cuenta que ya tiene el correo correcto (1.45):
     * cuando corregir el correo no sirve porque ya es de otra cuenta. Las
     * mismas condiciones: la cuenta de la compra nunca verificó su correo.
     */
    public function moveToAccount(User $user, Order $order): bool
    {
        return $this->changeBuyerEmail($user, $order);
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

    /**
     * La orden pagada que el organizador abrió con su número y el correo del
     * comprador (1.30): de su evento y solo en esta sesión (OrganizerOrders).
     * Nunca ve quién compró.
     */
    public function viewAsOrganizer(User $user, Order $order): Response
    {
        return $order->status === OrderStatus::Paid
            && OrganizerOrders::has(request(), $order)
            && $user->can('viewSales', $order->event)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Entregar una foto de la orden pagada por otro medio, como WhatsApp
     * (1.30): el admin, o el organizador en la orden que abrió. Solo lo que
     * se pagó en ella. Cuenta como descargada (DeliverPhoto).
     */
    public function deliverPhoto(User $user, Order $order, Photo $photo): Response
    {
        $allowed = $user->hasRole(Role::Admin)
            ? $order->status === OrderStatus::Paid
            : $this->viewAsOrganizer($user, $order)->allowed();

        if (! $allowed) {
            return Response::denyAsNotFound();
        }

        return PhotoAccess::of($order->entitlements)->whereKey($photo->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
