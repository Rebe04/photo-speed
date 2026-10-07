<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Enrollments\GetPhotographerEvent;
use App\Actions\Enrollments\GetPhotographerEvents;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Eventos para el fotógrafo: dónde está inscrito y dónde puede inscribirse.
 */
class EventController extends Controller
{
    public function index(Request $request, GetPhotographerEvents $events): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('photographer/events/index', $events->handle($user));
    }

    public function show(Request $request, Event $event, GetPhotographerEvent $data): Response
    {
        Gate::authorize('enroll', $event);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('photographer/events/show', $data->handle($event, $user));
    }
}
