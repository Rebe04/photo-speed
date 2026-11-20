<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Orders\GetOrganizerOrder;
use App\Actions\Orders\OpenOrganizerOrder;
use App\Actions\Purchases\DeliverPhoto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\OrderLookupRequest;
use App\Models\Event;
use App\Models\Order;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El organizador entrega las fotos de una orden pagada de su evento (tarea
 * 1.30): la abre con su número y el correo del comprador, y desde ahí las
 * ve en grande y las descarga para mandárselas, por ejemplo por WhatsApp.
 */
class EventOrderController extends Controller
{
    public function lookup(OrderLookupRequest $request, Event $event, OpenOrganizerOrder $open): RedirectResponse
    {
        /** @var User $organizer */
        $organizer = $request->user();

        $order = $open->handle($request, $event, $organizer, $request->orderId(), $request->email());

        return to_route('organizer.events.orders.show', [$event, $order]);
    }

    public function show(Event $event, Order $order, GetOrganizerOrder $data): Response
    {
        abort_unless($order->event_id === $event->id, 404);
        Gate::authorize('viewAsOrganizer', $order);

        return Inertia::render('organizer/events/order', $data->handle($order));
    }

    public function download(Request $request, Event $event, Order $order, Photo $photo, DeliverPhoto $deliver): RedirectResponse
    {
        abort_unless($order->event_id === $event->id, 404);
        Gate::authorize('deliverPhoto', [$order, $photo]);

        /** @var User $organizer */
        $organizer = $request->user();

        return redirect()->away($deliver->handle($order, $photo, $organizer));
    }
}
