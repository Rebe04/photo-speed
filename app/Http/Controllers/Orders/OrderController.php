<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Orders\GetOrder;
use App\Actions\Payments\SyncPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La página de una orden (1.13): lo que se compró y su estado. Al volver de
 * la pasarela, y mientras el banco aprueba un pago, le pregunta a la pasarela
 * (1.14): así no depende solo de su aviso. Ya pagada, deja descargar sus
 * fotos (1.16).
 */
class OrderController extends Controller
{
    /** Segundos entre dos preguntas a la pasarela por el mismo pago. */
    public const int SYNC_EVERY_SECONDS = 3;

    public function show(Request $request, Order $order, GetOrder $data, SyncPayment $sync): Response
    {
        Gate::authorize('view', $order);

        $this->sync($request, $order, $sync);

        return Inertia::render('public/orders/show', $data->handle($order, $request->user()));
    }

    /**
     * La pasarela agrega `?id=` con su transacción al volver. Solo cuenta si
     * es de este intento: la consulta va del servidor a la pasarela. Sin él
     * (el botón atrás, otra pestaña) se pregunta por la referencia del
     * intento: puede que el comprador ya esté pagando.
     */
    private function sync(Request $request, Order $order, SyncPayment $sync): void
    {
        $payment = $order->latestPayment;
        $transactionId = $request->string('id')->trim()->toString() ?: null;

        if ($payment === null || $payment->status !== PaymentStatus::Pending
            || ! in_array($order->status, [OrderStatus::Pending, OrderStatus::Expired], true)
            || $payment->checked_at?->isAfter(now()->subSeconds(self::SYNC_EVERY_SECONDS))) {
            return;
        }

        $sync->handle($payment, $transactionId);
        $order->refresh()->unsetRelation('latestPayment');
    }
}
