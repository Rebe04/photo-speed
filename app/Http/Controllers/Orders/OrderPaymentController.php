<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Payments\StartPayment;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Pagar» en la página de la orden (1.14): lleva a la página de la pasarela.
 */
class OrderPaymentController extends Controller
{
    public function __invoke(Order $order, StartPayment $start): Response
    {
        Gate::authorize('view', $order);

        return Inertia::location($start->handle($order));
    }
}
