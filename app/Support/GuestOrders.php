<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Las órdenes que se crearon en este navegador (1.13, 1.26). Se guardan en
 * la sesión y, si se compró sin sesión, también en una cookie cifrada que
 * dura `photospeed.guest_orders_days` días. Así la persona vuelve a su
 * orden aunque la sesión venza (2 horas sin actividad) o el pago la
 * devuelva más tarde. Ninguna de las dos inicia sesión (§4.3).
 */
class GuestOrders
{
    public const string SESSION_KEY = 'orders.created';

    public const string COOKIE = 'photospeed_orders';

    /** Solo las más recientes, para que la cookie no crezca sin límite. */
    private const int MAX = 20;

    public static function remember(Request $request, Order $order): void
    {
        $request->session()->push(self::SESSION_KEY, $order->id);

        // Con cuenta, la orden ya es suya. La cookie sobreviviría a cerrar la
        // sesión en un celular prestado.
        if ($request->user() !== null) {
            return;
        }

        $ids = array_slice(array_values(array_unique([...self::fromCookie($request), $order->id])), -self::MAX);

        Cookie::queue(self::COOKIE, (string) json_encode($ids), (int) config('photospeed.guest_orders_days') * 24 * 60);
    }

    public static function has(Request $request, Order $order): bool
    {
        $session = (array) $request->session()->get(self::SESSION_KEY, []);

        return in_array($order->id, $session, true) || in_array($order->id, self::fromCookie($request), true);
    }

    /**
     * @return list<int>
     */
    private static function fromCookie(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $ids = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($ids) ? array_values(array_filter($ids, is_int(...))) : [];
    }
}
