<?php

namespace App\Http\Controllers\PublicLinks;

use App\Actions\LinkPage\GetLinkPage;
use App\Actions\LinkPage\RecordLinkPageHit;
use App\Enums\LinkPageHitKind;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LinkPageLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La página de enlaces y el QR de los pendones (docs/ESPECIFICACION.md §8,
 * tarea 1.31), con cuenta o sin ella. Cada fila pasa por aquí para contar
 * el clic; el destino sale de lo guardado, nunca de la URL.
 */
class LinkPageController extends Controller
{
    /**
     * /qr, la dirección impresa en los pendones: cuenta el escaneo y lleva a
     * la página. Ignora los parámetros que traiga.
     */
    public function qr(Request $request, RecordLinkPageHit $record): RedirectResponse
    {
        $record->arrival($request, LinkPageHitKind::Scan);

        return to_route('links.show');
    }

    public function show(Request $request, GetLinkPage $page, RecordLinkPageHit $record): Response
    {
        $record->arrival($request, LinkPageHitKind::Visit);

        return Inertia::render('public/links', $page->handle());
    }

    public function link(Request $request, int $link, RecordLinkPageHit $record): RedirectResponse
    {
        $target = LinkPageLink::query()->whereKey($link)->where('is_active', true)->first();

        if ($target === null) {
            return to_route('links.show');
        }

        $record->click($request, $target);

        return redirect()->away($target->url);
    }

    public function event(Request $request, string $slug, RecordLinkPageHit $record): RedirectResponse
    {
        $event = Event::query()->visibleToPublic()->where('slug', $slug)->first();

        if ($event === null) {
            return to_route('links.show');
        }

        $record->click($request, $event);

        return to_route('events.show', $event);
    }
}
