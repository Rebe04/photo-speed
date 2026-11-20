<?php

namespace App\Actions\Orders;

use App\Enums\ManualPaymentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use App\Support\PricedCart;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Orden manual (docs/ESPECIFICACION.md §4.3): el comprador le pagó al
 * superadmin fuera de la pasarela (transferencia, Nequi o efectivo) y el
 * superadmin registra la compra por él, con el carrito que armó buscando sus
 * fotos.
 *
 * Es una orden como cualquier otra, a nombre del correo del comprador (su
 * cuenta se crea o se vincula como en el checkout): queda pagada con un pago
 * `manual` aprobado, sin comisión de pasarela, y desde ahí sigue el camino de
 * siempre (OrderPaid: derechos de descarga, reparto en el libro y el correo
 * al comprador). El retracto y Devoluciones funcionan igual.
 */
class PlaceManualOrder
{
    public const string GATEWAY = 'manual';

    public function __construct(private readonly CreateOrder $createOrder) {}

    /**
     * @throws ValidationException si el carrito no se puede vender o el monto no es el total
     */
    public function handle(Event $event, PricedCart $cart, string $email, ManualPaymentMethod $method, ?string $reference, int $amount, User $admin): Order
    {
        // En el evento patrocinado nadie paga (§3.6, 1.28).
        if ($event->sponsored) {
            throw ValidationException::withMessages(['amount' => __('In this event the photos are free.')]);
        }

        if ($amount !== $cart->total()) {
            throw ValidationException::withMessages(['amount' => __('The amount received must be the order total.')]);
        }

        return DB::transaction(function () use ($event, $cart, $email, $method, $reference, $admin): Order {
            $order = $this->createOrder->handle($event, $cart, null, $email);

            $order->payments()->create([
                'gateway' => self::GATEWAY,
                'reference' => self::GATEWAY.'-'.Str::uuid(),
                'status' => PaymentStatus::Approved,
                'amount' => $order->subtotal,
                'charged_cents' => $order->subtotal * 100,
                'charged_currency' => 'COP',
                'method' => $method->value,
                'payload' => ['reference' => $reference, 'admin_id' => $admin->id],
                'expires_at' => now(),
                'checked_at' => now(),
            ]);

            $order->forceFill([
                'status' => OrderStatus::Paid,
                'paid_at' => now(),
                'gateway' => self::GATEWAY,
                'gateway_reference' => $reference,
                'gateway_fee' => 0,
            ])->save();

            OrderPaid::dispatch($order);

            Log::notice('Super admin placed a manual order.', [
                'admin_id' => $admin->id,
                'order' => $order->id,
                'amount' => $order->subtotal,
                'method' => $method->value,
            ]);

            return $order;
        });
    }
}
