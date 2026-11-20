<?php

namespace App\Http\Controllers\Orders;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\GuestOrders;
use App\Support\InAppBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * La orden pagada abierta en otro navegador con su enlace firmado
 * (OrderHandoff, tarea 1.29): queda recordada en este navegador y lleva a
 * su página. La firma la revisa el middleware `signed`. No inicia sesión.
 */
class OrderHandoffController extends Controller
{
    public function __invoke(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->status === OrderStatus::Paid, 404);

        GuestOrders::remember($request, $order);

        Log::info('Order opened in another browser.', [
            'order_id' => $order->id,
            'in_app' => InAppBrowser::app($request->userAgent()),
        ]);

        return to_route('orders.show', $order);
    }
}
