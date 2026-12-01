<?php

namespace App\Http\Controllers\Bibs;

use App\Actions\Bibs\GetBibPeople;
use App\Actions\Bibs\GetPersonFaces;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\FacePerson;
use App\Support\BibNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Personas del dorsal» y «Caras de la persona» (tarea 1.37), desde la
 * identificación de dorsales. Las usan el organizador y el admin: las rutas
 * están en routes/organizer.php y routes/admin.php, y cada uno tiene su
 * página con sus migas.
 */
class PersonFacesController extends Controller
{
    public function index(Request $request, Event $event, GetBibPeople $people): Response
    {
        Gate::authorize('identifyBibs', $event);
        $event->loadMissing('rules');

        $bib = BibNumber::normalize($request->string('bib')->toString());

        return Inertia::render($this->page($request, 'people'), [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'bibDigits' => $event->rules?->bib_min !== null ? $event->rules->bib_digits : null,
            ],
            'bib' => $bib,
            'people' => $bib !== null ? $people->handle($event, $bib) : [],
        ]);
    }

    public function show(Request $request, Event $event, FacePerson $facePerson, GetPersonFaces $faces): Response|RedirectResponse
    {
        Gate::authorize('identifyBibs', $event);

        $props = $faces->handle($event, $facePerson);
        /** @var array{currentPage: int, lastPage: int} $pagination */
        $pagination = $props['pagination'];

        // Después de separar las últimas caras de la última página.
        if ($pagination['currentPage'] > $pagination['lastPage']) {
            return redirect()->to($request->fullUrlWithQuery(['page' => $pagination['lastPage']]));
        }

        return Inertia::render($this->page($request, 'person'), $props);
    }

    /**
     * La página del admin (admin/bibs/…) o la del organizador (organizer/events/bib-…).
     */
    private function page(Request $request, string $name): string
    {
        return $request->routeIs('admin.*') ? "admin/bibs/{$name}" : "organizer/events/bib-{$name}";
    }
}
