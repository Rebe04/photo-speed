<?php

namespace App\Actions\LinkPage;

use App\Enums\LinkPageHitKind;
use App\Models\Event;
use App\Models\LinkPageHit;
use App\Models\LinkPageLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Guarda un escaneo, una visita o un clic de la página de enlaces
 * (docs/ESPECIFICACION.md §8, tarea 1.31). Sin IP ni nada de la persona.
 *
 * - No cuentan los robots que leen el enlace para su vista previa ni las
 *   peticiones HEAD.
 * - Un mismo navegador no suma otro escaneo ni otra visita antes de 30
 *   minutos: lo recuerda una cookie sin identificador. Por eso quien llega
 *   desde /qr no suma además una visita. Los clics cuentan todos.
 */
class RecordLinkPageHit
{
    public const string COOKIE = 'link_page_seen';

    public const int DEDUPE_MINUTES = 30;

    /** User-Agents de robots, vistas previas y clientes sin navegador. */
    private const string BOTS = '/bot\b|bot\/|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|meta-externalagent|whatsapp|telegram|discord|skype|embedly|pinterest|headless|lighthouse|curl|wget|python|go-http-client|okhttp/i';

    /**
     * Un escaneo de /qr o una visita directa a /enlaces.
     */
    public function arrival(Request $request, LinkPageHitKind $kind): void
    {
        if (! $this->countable($request) || $request->cookie(self::COOKIE) !== null) {
            return;
        }

        LinkPageHit::create(['kind' => $kind]);

        Cookie::queue(self::COOKIE, '1', self::DEDUPE_MINUTES);
    }

    /**
     * Un clic en una fila: un enlace propio o un evento.
     */
    public function click(Request $request, LinkPageLink|Event $target): void
    {
        if (! $this->countable($request)) {
            return;
        }

        LinkPageHit::create($target instanceof LinkPageLink
            ? ['kind' => LinkPageHitKind::Click, 'link_page_link_id' => $target->id, 'label' => $target->title]
            : ['kind' => LinkPageHitKind::Click, 'event_id' => $target->id, 'label' => $target->name]);
    }

    private function countable(Request $request): bool
    {
        if ($request->isMethod('HEAD')) {
            return false;
        }

        $userAgent = trim((string) $request->userAgent());

        return $userAgent !== '' && preg_match(self::BOTS, $userAgent) !== 1;
    }
}
