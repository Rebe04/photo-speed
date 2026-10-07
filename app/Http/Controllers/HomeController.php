<?php

namespace App\Http\Controllers;

use App\Actions\Home\GetHomePageData;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Ancho que ocupa la foto del hero. Debe coincidir con SIZES de
     * resources/js/components/marketing/viewfinder-hero.tsx.
     */
    public const HERO_SIZES = '(min-width: 1024px) 600px, 100vw';

    public function __invoke(GetHomePageData $homePageData): Response
    {
        $props = $homePageData->handle();

        return Inertia::render('welcome', $props)
            ->withViewData('preloadImage', $props['hero'] ? [
                ...$props['hero']['image'],
                'sizes' => self::HERO_SIZES,
            ] : null);
    }
}
