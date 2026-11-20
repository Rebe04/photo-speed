<?php

namespace App\Actions\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Order;
use Illuminate\Support\Str;

/**
 * La orden de $0, con un cupón gratis (docs/ESPECIFICACION.md §3.5, tarea
 * 1.27): queda pagada sin pasar por la pasarela, como la orden manual, sin
 * comisión de pasarela. Lleva un pago `coupon` aprobado por $0, para que
 * siga el camino de siempre (OrderPaid: derechos de descarga, reparto en el
 * libro y el correo al comprador) y el retracto la encuentre.
 *
 * También la descarga gratis del evento patrocinado (§3.6, tarea 1.28): una
 * orden de $0 sin cupón, con un pago `sponsored`.
 *
 * Va dentro de la transacción que crea la orden (CreateOrder).
 */
class PayFreeOrder
{
    public const string GATEWAY = 'coupon';

    /** La descarga gratis del evento patrocinado (§3.6, 1.28): sin cupón. */
    public const string SPONSORED_GATEWAY = 'sponsored';

    public function handle(Order $order): void
    {
        $gateway = $order->coupon_id === null && $order->event()->value('sponsored') ? self::SPONSORED_GATEWAY : self::GATEWAY;

        $order->payments()->create([
            'gateway' => $gateway,
            'reference' => $gateway.'-'.Str::uuid(),
            'status' => PaymentStatus::Approved,
            'amount' => 0,
            'charged_cents' => 0,
            'charged_currency' => 'COP',
            'payload' => $order->coupon_id === null ? [] : ['coupon_id' => $order->coupon_id],
            'expires_at' => now(),
            'checked_at' => now(),
        ]);

        $order->forceFill([
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'gateway' => $gateway,
            'gateway_fee' => 0,
        ])->save();

        OrderPaid::dispatch($order);
    }
}
