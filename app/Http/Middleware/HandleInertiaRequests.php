<?php

namespace App\Http\Middleware;

use App\Rules\Turnstile;
use App\Support\InAppBrowser;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->getRoleNames() ?? [],
                // Eventos de hoy e invitaciones a fotógrafos (config/photospeed.php).
                'isSuperAdmin' => (bool) $request->user()?->isSuperAdmin(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // La llave pública de Turnstile (1.22), o null si no se pide. Va
            // aquí y no en Vite: cambiarla no obliga a compilar de nuevo.
            'turnstileSiteKey' => Turnstile::siteKey(),
            // El navegador de Facebook, Instagram, Messenger o TikTok (1.29):
            // ahí las descargas no se guardan y se avisa que se abra en Chrome.
            'inAppBrowser' => InAppBrowser::detect($request->userAgent()),
        ];
    }
}
