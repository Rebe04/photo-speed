<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Las órdenes que el organizador abrió en esta sesión con su número y el
 * correo del comprador (tarea 1.30), para entregarle sus fotos. Solo viven
 * en la sesión: así nunca ve una lista de órdenes ni recorre los números
 * para saber quién compró qué (§12, decisión 22).
 */
final class OrganizerOrders
{
    public const string SESSION_KEY = 'organizer.orders';

    /** Solo las más recientes, para que la sesión no crezca sin límite. */
    private const int MAX = 20;

    public static function remember(Request $request, Order $order): void
    {
        $ids = array_slice(array_values(array_unique([...self::ids($request), $order->id])), -self::MAX);

        $request->session()->put(self::SESSION_KEY, $ids);
    }

    public static function has(Request $request, Order $order): bool
    {
        return in_array($order->id, self::ids($request), true);
    }

    /**
     * @return list<int>
     */
    private static function ids(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        return array_values(array_filter((array) $request->session()->get(self::SESSION_KEY, []), is_int(...)));
    }
}
