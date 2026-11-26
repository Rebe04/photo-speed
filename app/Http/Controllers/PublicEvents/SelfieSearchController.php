<?php

namespace App\Http\Controllers\PublicEvents;

use App\Actions\Faces\RecordFaceConsent;
use App\Actions\PublicEvents\GetSelfieResults;
use App\Actions\PublicEvents\SearchPhotosBySelfie;
use App\Enums\FaceConsentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicEvents\SearchSelfieRequest;
use App\Models\Event;
use App\Support\Selfie;
use App\Support\SelfieMatch;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Búsqueda por selfie en el evento (docs/ESPECIFICACION.md §6, tarea 1.12b),
 * con cuenta o sin ella. El selfie se procesa en el request y se descarta:
 * solo se guarda el resultado, en la sesión.
 */
class SelfieSearchController extends Controller
{
    public function store(SearchSelfieRequest $request, Event $event, RecordFaceConsent $consent, SearchPhotosBySelfie $search): RedirectResponse
    {
        // Antes de abrir las ventas y sin preventa no se buscan fotos (1.33):
        // el selfie no se procesa ni deja consentimiento.
        if (! $event->showsPhotos()) {
            return to_route('events.show', $event);
        }

        $consent->handle($request, FaceConsentPurpose::Search, event: $event);

        try {
            $match = $search->handle($event, Selfie::bytes($request->selfie()));
        } catch (RekognitionException $exception) {
            report($exception);

            throw ValidationException::withMessages(['selfie' => __('We could not search your photos. Try again in a few minutes.')]);
        }

        $request->session()->put(SelfieMatch::sessionKey($event->id), $match->toArray());

        return to_route('events.selfie.show', $event);
    }

    public function show(Request $request, Event $event, GetSelfieResults $results): Response|RedirectResponse
    {
        Gate::authorize('view', $event);

        $match = SelfieMatch::fromSession($request->session()->get(SelfieMatch::sessionKey($event->id)));

        // Sin una búsqueda en esta sesión, el selfie se sube desde la página
        // del evento; sin fotos a la vista (1.33), esa página da el aviso.
        if ($match === null || ! $event->showsPhotos()) {
            return to_route('events.show', $event);
        }

        return Inertia::render('public/events/selfie', $results->handle($event, $match));
    }
}
