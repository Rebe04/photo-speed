<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Events\GetAdminEvents;
use App\Actions\Events\CancelEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelEventRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Eventos del superadmin (docs/ESPECIFICACION.md §4.1, tarea 1.41): todos
 * los publicados, para cancelar uno que el organizador canceló. Sin fotos ni
 * órdenes se borra; con ellas queda oculto y sin ventas.
 */
class EventController extends Controller
{
    public function index(Request $request, GetAdminEvents $events): Response
    {
        Gate::authorize('cancelAny', Event::class);

        /** @var User $admin */
        $admin = $request->user();

        return Inertia::render('admin/events/index', $events->handle(
            trim($request->string('q')->limit(100, '')->toString()),
            $admin,
        ));
    }

    public function destroy(CancelEventRequest $request, Event $event, CancelEvent $cancel): RedirectResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $deleted = $cancel->handle($event, $admin, $request->reason());

        Inertia::flash('toast', ['type' => 'success', 'message' => $deleted
            ? __('Event :event deleted.', ['event' => $event->name])
            : __('Event :event cancelled: it is hidden and no longer sells.', ['event' => $event->name])]);

        return back();
    }
}
