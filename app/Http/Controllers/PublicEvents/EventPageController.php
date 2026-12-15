<?php

namespace App\Http\Controllers\PublicEvents;

use App\Actions\PublicEvents\GetBibFaces;
use App\Actions\PublicEvents\GetPublicEvent;
use App\Actions\PublicEvents\GetUnidentifiedPhotos;
use App\Actions\PublicEvents\SearchPhotosByBib;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublicEvents\ChooseBibFaceRequest;
use App\Http\Requests\PublicEvents\SearchBibRequest;
use App\Models\Event;
use App\Support\BibFaceChoice;
use App\Support\BibFaceChoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Páginas públicas del evento (1.12), con cuenta o sin ella: el evento con
 * su buscador, los resultados por dorsal y las fotos no identificadas (en
 * un evento sin dorsales, todas sus fotos, 1.23).
 */
class EventPageController extends Controller
{
    /**
     * Ancho que ocupa la portada. Debe coincidir con sizes de la portada en
     * resources/js/pages/public/events/show.tsx.
     */
    public const COVER_SIZES = '(min-width: 1024px) 800px, 100vw';

    public function show(Event $event, GetPublicEvent $data): Response
    {
        Gate::authorize('view', $event);

        $props = $data->handle($event);
        $cover = $props['event']['cover'];

        return Inertia::render('public/events/show', $props)
            ->withViewData('preloadImage', $cover !== null ? [...$cover, 'sizes' => self::COVER_SIZES] : null);
    }

    public function results(SearchBibRequest $request, Event $event, SearchPhotosByBib $search): Response|RedirectResponse
    {
        // Sin dorsales (1.23) no hay qué buscar: la página del evento ofrece el selfie.
        // Antes de abrir las ventas y sin preventa (1.33), la página del
        // evento solo avisa que las fotos vienen pronto.
        if (! $event->uses_bibs || ! $event->showsPhotos()) {
            return to_route('events.show', $event);
        }

        $bib = $request->bibNumber();

        return Inertia::render('public/events/results', $search->handle($event, $bib, $this->choices($request, $event)->for($bib)));
    }

    /**
     * «¿Cuál eres tú?» (1.36): la cara que elige queda en su sesión y de
     * ella salen sus fotos y su paquete. Solo una de las caras del dorsal, y
     * una por dorsal: se pueden comprar los paquetes de varios en una orden.
     */
    public function chooseFace(ChooseBibFaceRequest $request, Event $event, GetBibFaces $bibFaces): RedirectResponse
    {
        $bib = $request->bibNumber();
        $person = $bibFaces->personOfFace($event, $bib, $request->faceId());

        if ($person === null) {
            return to_route('events.results', [$event, 'dorsal' => $bib])
                ->withErrors(['face' => __('That face is no longer among the photos of this bib. Choose again.')]);
        }

        $this->remember($request, $event, $this->choices($request, $event)->with(new BibFaceChoice($bib, $person)));

        return to_route('events.results', [$event, 'dorsal' => $bib]);
    }

    /**
     * «No soy yo»: vuelve a preguntar «¿Cuál eres tú?» en ese dorsal. Las
     * caras de los otros dorsales siguen elegidas.
     */
    public function forgetFace(SearchBibRequest $request, Event $event): RedirectResponse
    {
        $bib = $request->bibNumber();
        $this->remember($request, $event, $this->choices($request, $event)->without($bib));

        return to_route('events.results', [$event, 'dorsal' => $bib]);
    }

    private function choices(Request $request, Event $event): BibFaceChoices
    {
        return BibFaceChoices::fromSession($request->session()->get(BibFaceChoices::sessionKey($event->id)));
    }

    private function remember(Request $request, Event $event, BibFaceChoices $choices): void
    {
        $key = BibFaceChoices::sessionKey($event->id);

        $choices->isEmpty()
            ? $request->session()->forget($key)
            : $request->session()->put($key, $choices->toArray());
    }

    public function unidentified(Event $event, GetUnidentifiedPhotos $photos): Response|RedirectResponse
    {
        Gate::authorize('view', $event);

        if (! $event->showsPhotos()) {
            return to_route('events.show', $event);
        }

        return Inertia::render('public/events/unidentified', $photos->handle($event));
    }
}
