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
    /** Marca en la URL de quien llega desde /qr. */
    public const string FROM_QR = 'qr';

    /**
     * /qr, la dirección impresa en los pendones: cuenta el escaneo y lleva a
     * la página. Ignora los parámetros que traiga.
     */
    public function qr(Request $request, RecordLinkPageHit $record): RedirectResponse
    {
        $record->arrival($request, LinkPageHitKind::Scan);

        return to_route('links.show', ['origen' => self::FROM_QR]);
    }

    /**
     * Quien llega desde /qr no suma además una visita. La marca va en la URL
     * porque el lector de QR suele abrir /qr con sus propias cookies y el
     * navegador abre /enlaces sin ellas (pasó en producción).
     */
    public function show(Request $request, GetLinkPage $page, RecordLinkPageHit $record): Response
    {
        if ($request->query('origen') !== self::FROM_QR) {
            $record->arrival($request, LinkPageHitKind::Visit);
        }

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
