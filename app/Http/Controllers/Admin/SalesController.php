<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Payouts\PreviewSettlement;
use App\Actions\Sales\GetAdminOrder;
use App\Actions\Sales\GetEventOrders;
use App\Actions\Sales\GetSalesEvents;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Order;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ventas por evento del admin, con todo el detalle (docs/ESPECIFICACION.md
 * §8, tarea 1.18b): los eventos con ventas, las órdenes pagadas de cada uno
 * y el detalle de cada orden, con su comprador y su reparto.
 */
class SalesController extends Controller
{
    public function index(GetSalesEvents $events): Response
    {
        Gate::authorize('viewSales', Order::class);

        return Inertia::render('admin/sales/index', $events->handle());
    }

    public function event(Request $request, Event $event, GetEventOrders $orders, PreviewSettlement $preview): Response
    {
        Gate::authorize('viewSales', Order::class);

        $search = trim($request->string('q')->limit(100, '')->toString());

        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('admin/sales/event', [
            ...$orders->handle($event, $search, $admin),
            // La vista previa de «Liquidar ahora» del evento, solo el
            // superadmin y solo al abrir el diálogo (1.43).
            ...($admin->can('settle', Payout::class) ? ['settlementPreview' => Inertia::optional(fn (): array => $preview->handle($event))] : []),
        ]);
    }

    public function order(Request $request, Order $order, GetAdminOrder $detail): Response
    {
        Gate::authorize('viewSales', Order::class);

        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('admin/sales/order', $detail->handle($order, $admin));
    }
}
