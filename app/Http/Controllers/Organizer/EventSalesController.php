<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Sales\GetEventSales;
use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ventas del evento para su organizador: sus fotógrafos y su comisión (1.17).
 */
class EventSalesController extends Controller
{
    public function index(Event $event, GetEventSales $sales): Response
    {
        Gate::authorize('viewSales', $event);

        return Inertia::render('organizer/events/sales', $sales->handle($event));
    }
}
