<?php

namespace App\Http\Controllers\Bibs;

use App\Actions\Bibs\JoinSplitPerson;
use App\Actions\Bibs\MergePeople;
use App\Actions\Bibs\SplitPersonFaces;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bibs\MergePeopleRequest;
use App\Http\Requests\Bibs\SplitPersonFacesRequest;
use App\Models\Event;
use App\Models\FacePerson;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Separar caras de una persona y volver a unirlas, desde «Caras de la
 * persona», y unir varias personas en una, desde «Personas del dorsal»
 * (tarea 1.37). La usan el organizador y el admin: las rutas están en
 * routes/organizer.php y routes/admin.php.
 */
class PersonSplitController extends Controller
{
    public function store(SplitPersonFacesRequest $request, Event $event, FacePerson $facePerson, SplitPersonFaces $split): RedirectResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();
        $faces = $request->faceIds();
        $split->handle($event, $facePerson, $faces, $reviewer);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(
            '{1} :count face is now another person. Their photos are updated in a couple of minutes.|[2,*] :count faces are now another person. Their photos are updated in a couple of minutes.',
            count($faces),
        )]);

        return back();
    }

    public function destroy(Request $request, Event $event, FacePerson $facePerson, JoinSplitPerson $join): RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $origin = $join->handle($event, $facePerson);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The faces are back with this person. Their photos are updated in a couple of minutes.')]);

        return $this->toPerson($request, $event, $origin);
    }

    /**
     * «Unir» desde «Personas del dorsal»: lleva a la persona que se quedó.
     */
    public function merge(MergePeopleRequest $request, Event $event, MergePeople $merge): RedirectResponse
    {
        $result = $merge->handle($event, $request->personIds());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':count people are now one. Their photos are updated in a couple of minutes.', ['count' => $result['merged']])]);

        return $this->toPerson($request, $event, $result['person']);
    }

    private function toPerson(Request $request, Event $event, FacePerson $person): RedirectResponse
    {
        $route = $request->routeIs('admin.*') ? 'admin.events.bibs.people.show' : 'organizer.events.bibs.people.show';

        return redirect()->route($route, [$event, $person]);
    }
}
