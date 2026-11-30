<?php

namespace App\Http\Controllers\Bibs;

use App\Actions\Bibs\AssignPersonBib;
use App\Actions\Bibs\UnassignPersonBib;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bibs\AssignPersonBibRequest;
use App\Models\Event;
use App\Models\FacePerson;
use App\Models\User;
use App\Support\BibNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * El dorsal asignado a mano a una persona del evento (tarea 1.35), desde la
 * identificación de dorsales. La usan el organizador y el admin: las rutas
 * están en routes/organizer.php y routes/admin.php.
 */
class PersonBibController extends Controller
{
    public function store(AssignPersonBibRequest $request, Event $event, FacePerson $facePerson, AssignPersonBib $assign): RedirectResponse
    {
        /** @var User $reviewer */
        $reviewer = $request->user();
        $person = $assign->handle($event, $facePerson, $request->bibNumber(), $reviewer);

        return $this->back(__('Bib :bib assigned to this person.', ['bib' => $this->shown($event, (string) $person->assigned_bib_number)]));
    }

    public function destroy(Event $event, FacePerson $facePerson, UnassignPersonBib $unassign): RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $bib = (string) $facePerson->assigned_bib_number;
        $unassign->handle($event, $facePerson);

        return $this->back(__('Bib :bib is no longer assigned to this person.', ['bib' => $this->shown($event, $bib)]));
    }

    /**
     * El dorsal como se imprime en el evento («005», 1.34).
     */
    private function shown(Event $event, string $bib): string
    {
        return BibNumber::pad((int) $bib, $event->rules?->bib_digits);
    }

    private function back(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
