<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Purchases\DeliverPhoto;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * El admin baja una foto de la orden pagada para entregársela al comprador
 * por otro medio, como WhatsApp (tarea 1.30). Cuenta como descargada.
 */
class OrderPhotoController extends Controller
{
    public function __invoke(Request $request, Order $order, Photo $photo, DeliverPhoto $deliver): RedirectResponse
    {
        Gate::authorize('deliverPhoto', [$order, $photo]);

        /** @var User $admin */
        $admin = $request->user();

        return redirect()->away($deliver->handle($order, $photo, $admin));
    }
}
