<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Refunds\GetSurplusPayments;
use App\Actions\Refunds\MarkPaymentRefunded;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RefundPaymentRequest;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Devoluciones de pagos sobrantes (docs/ESPECIFICACION.md §9, tarea 1.18b):
 * los pagos aprobados que no pagaron su orden. El admin los devuelve a mano
 * y registra la referencia; al comprador le llega un correo.
 */
class RefundController extends Controller
{
    public function index(Request $request, GetSurplusPayments $payments): Response
    {
        Gate::authorize('viewAny', Payment::class);

        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('admin/finances/refunds', $payments->handle($admin));
    }

    public function store(RefundPaymentRequest $request, Payment $payment, MarkPaymentRefunded $markRefunded): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $markRefunded->handle($payment, $request->reference(), $request->refundedAt(), $admin);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refund registered. We emailed :email.', ['email' => $payment->order->buyer->email])]);

        return back();
    }
}
