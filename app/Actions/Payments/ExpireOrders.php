<?php

namespace App\Actions\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SponsorPackageStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SponsorPackage;

/**
 * Vence las órdenes sin pagar y cierra los intentos que nunca llegaron a la
 * pasarela (docs/ESPECIFICACION.md §9, tarea 1.14). Si después se aprueba
 * un pago, la orden igual queda pagada (ApplyPaymentUpdate).
 */
class ExpireOrders
{
    /**
     * @return array{orders: int, payments: int, packages: int}
     */
    public function handle(): array
    {
        $orders = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('created_at', '<=', now()->subHours((int) config('photospeed.order_expiry_hours')))
            ->update(['status' => OrderStatus::Expired, 'updated_at' => now()]);

        // Los paquetes del evento patrocinado que nunca se pagaron en línea
        // vencen igual (1.28b). Si después se aprueba un pago, igual queda
        // aprobado (ApplyPaymentUpdate).
        $packages = SponsorPackage::query()
            ->where('status', SponsorPackageStatus::AwaitingPayment)
            ->where('created_at', '<=', now()->subHours((int) config('photospeed.order_expiry_hours')))
            ->update(['status' => SponsorPackageStatus::Expired, 'updated_at' => now()]);

        // Sin transacción, con la página de la pasarela vencida hace rato y ya
        // consultados después de vencer: el comprador no pagó. La conciliación
        // ya no pregunta por ellos.
        $payments = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->whereNull('transaction_id')
            ->where('expires_at', '<=', now()->subHour())
            ->whereColumn('checked_at', '>=', 'expires_at')
            ->update(['status' => PaymentStatus::Expired, 'updated_at' => now()]);

        return ['orders' => $orders, 'payments' => $payments, 'packages' => $packages];
    }
}
