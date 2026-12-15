<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Orders\ChangeBuyerEmail;
use App\Actions\Orders\MoveOrderToAccount;
use App\Actions\Orders\ResendPurchaseEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeBuyerEmailRequest;
use App\Http\Requests\Admin\MoveOrderToAccountRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Soporte de una orden pagada desde Ventas (tarea 1.26): reenviar el correo
 * de compra (cualquier admin) y corregir un correo mal escrito (solo el
 * superadmin). Vuelve al detalle de la orden.
 */
class OrderSupportController extends Controller
{
    public function resendPurchase(Request $request, Order $order, ResendPurchaseEmail $resend): RedirectResponse
    {
        Gate::authorize('resendPurchase', $order);

        /** @var User $admin */
        $admin = $request->user();
        $sent = $resend->handle($order, $admin);

        Inertia::flash('toast', $sent
            ? ['type' => 'success', 'message' => __('We sent the purchase email again to :email.', ['email' => $order->buyer->email])]
            : ['type' => 'error', 'message' => __('The purchase email was sent a moment ago. Wait a minute before sending it again.')]);

        return to_route('admin.orders.show', $order);
    }

    public function changeBuyerEmail(ChangeBuyerEmailRequest $request, Order $order, ChangeBuyerEmail $change): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $change->handle($order, $request->email(), $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We corrected the email and sent the purchase email to :email.', ['email' => $request->email()])]);

        return to_route('admin.orders.show', $order);
    }

    public function moveToAccount(MoveOrderToAccountRequest $request, Order $order, MoveOrderToAccount $move): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $account = $request->account();
        $move->handle($order, $account, $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('We moved the purchase to the account of :email and sent it the purchase email.', ['email' => $account->email])]);

        return to_route('admin.orders.show', $order);
    }
}
