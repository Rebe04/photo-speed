<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Support\Facades\URL;

/**
 * Pasar la orden pagada del navegador de Facebook o Instagram a Chrome o
 * Safari (tarea 1.29). Allá las descargas no se guardan, y la orden sin
 * cuenta solo la recuerda ese navegador (GuestOrders). El enlace va firmado,
 * vence en `order_handoff_minutes` y, al abrirlo, deja la orden recordada en
 * el otro navegador como si se hubiera creado ahí. No inicia sesión (§4.3).
 *
 * Solo lo recibe quien ya puede ver la orden, en su página.
 */
final class OrderHandoff
{
    public static function url(Order $order): string
    {
        return URL::temporarySignedRoute(
            'orders.handoff',
            now()->addMinutes((int) config('photospeed.order_handoff_minutes')),
            ['order' => $order->id],
        );
    }
}
