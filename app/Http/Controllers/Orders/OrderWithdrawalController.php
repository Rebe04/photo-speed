<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Orders\WithdrawOrder;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * «Deshacer la compra» en la página de la orden pagada (retracto, §9, tarea
 * 1.19c): la deshace quien puede verla.
 */
class OrderWithdrawalController extends Controller
{
    public function __invoke(Order $order, WithdrawOrder $withdraw): RedirectResponse
    {
        Gate::authorize('withdraw', $order);

        $withdraw->handle($order);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You undid the purchase. We will refund everything you paid.')]);

        return redirect()->route('orders.show', $order);
    }
}
