<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Events\GetEventRulesFormData;
use App\Actions\Events\UpdateEventRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\EventRulesRequest;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reglas del evento: precios, comisión del organizador, inscripción, cupos,
 * fechas límite e instrucciones para los fotógrafos (docs/ESPECIFICACION.md §3.1).
 */
class EventRulesController extends Controller
{
    public function edit(Event $event, GetEventRulesFormData $formData): Response
    {
        Gate::authorize('update', $event);

        return Inertia::render('organizer/events/rules', $formData->handle($event));
    }

    public function update(EventRulesRequest $request, Event $event, UpdateEventRules $updateRules): RedirectResponse
    {
        $updateRules->handle($event, $request->rulesData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rules saved.')]);

        return to_route('organizer.events.rules.edit', $event);
    }
}
