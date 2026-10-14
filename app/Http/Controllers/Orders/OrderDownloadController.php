<?php

namespace App\Http\Controllers\Orders;

use App\Actions\Purchases\DownloadPhoto;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Photo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * La descarga de una foto desde la orden pagada (1.16), también sin sesión
 * en el navegador que la creó (OrderPolicy).
 */
class OrderDownloadController extends Controller
{
    public function __invoke(Order $order, Photo $photo, DownloadPhoto $download): RedirectResponse
    {
        Gate::authorize('downloadPhoto', [$order, $photo]);

        return redirect()->away($download->handle($photo, $order->buyer_id));
    }
}
