<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Events\CreateEvent;
use App\Actions\Events\DeleteEvent;
use App\Actions\Events\GetEventFormData;
use App\Actions\Events\GetOrganizerEvents;
use App\Actions\Events\PublishEvent;
use App\Actions\Events\UpdateEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\EventRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis eventos»: el organizador crea sus eventos en borrador, los edita y
 * los publica (docs/ESPECIFICACION.md §4.1).
 */
class EventController extends Controller
{
    public function index(Request $request, GetOrganizerEvents $events): Response
    {
        Gate::authorize('viewAny', Event::class);

        return Inertia::render('organizer/events/index', [
            'events' => $events->handle($this->user($request)),
        ]);
    }

    public function create(GetEventFormData $formData): Response
    {
        Gate::authorize('create', Event::class);

        return Inertia::render('organizer/events/create', [
            'sports' => $formData->sports(),
        ]);
    }

    public function store(EventRequest $request, CreateEvent $createEvent): RedirectResponse
    {
        $event = $createEvent->handle($this->user($request), $request->eventData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft created. Upload the cover and publish it when it is ready.')]);

        return to_route('organizer.events.edit', $event);
    }

    public function edit(Request $request, Event $event, GetEventFormData $formData): Response
    {
        Gate::authorize('update', $event);

        return Inertia::render('organizer/events/edit', [
            'event' => $formData->event($event, $this->user($request)),
            'sports' => $formData->sports($event),
        ]);
    }

    public function update(EventRequest $request, Event $event, UpdateEvent $updateEvent): RedirectResponse
    {
        $updateEvent->handle($event, $request->eventData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes saved.')]);

        return to_route('organizer.events.edit', $event);
    }

    public function publish(Event $event, PublishEvent $publishEvent): RedirectResponse
    {
        Gate::authorize('publish', $event);

        $publishEvent->handle($event);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The event is published.')]);

        return to_route('organizer.events.edit', $event);
    }

    public function destroy(Event $event, DeleteEvent $deleteEvent): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $deleteEvent->handle($event);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Draft deleted.')]);

        return to_route('organizer.events.index');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
