<?php

namespace App\Http\Controllers;

use App\Actions\Events\OpenEventSales;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * «Abrir ventas» (1.33), desde el panel del organizador y desde Admin →
 * Ventas → el evento. La confirmación la pide la página.
 */
class EventSalesOpeningController extends Controller
{
    public function __invoke(Request $request, Event $event, OpenEventSales $openSales): RedirectResponse
    {
        Gate::authorize('openSales', $event);

        /** @var User $user */
        $user = $request->user();

        $openSales->handle($event, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sales are open. Buyers can now buy their photos.')]);

        return back();
    }
}
