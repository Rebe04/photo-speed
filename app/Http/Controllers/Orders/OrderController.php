<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Orders\GetOrder;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La página de una orden (1.13): lo que se compró y su estado. El pago se
 * conecta en la 1.14.
 */
class OrderController extends Controller
{
    public function show(Order $order, GetOrder $data): Response
    {
        Gate::authorize('view', $order);

        return Inertia::render('public/orders/show', $data->handle($order));
    }
}
