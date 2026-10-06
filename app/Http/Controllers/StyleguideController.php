<?php

namespace App\Http\Controllers;

use App\Support\Demo\DemoCatalog;
use App\Support\Demo\DemoData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guía de estilo y pantallas de muestra con datos de ejemplo (solo en local).
 */
class StyleguideController extends Controller
{
    public function __construct(private readonly DemoData $demo) {}

    public function index(): Response
    {
        return Inertia::render('styleguide/index', $this->demo->styleguide());
    }

    public function home(): Response
    {
        $props = $this->demo->home();

        return Inertia::render('welcome', $props)
            ->withViewData('preloadImage', isset($props['hero']) ? [
                ...$props['hero']['image'],
                // Debe coincidir con SIZES de viewfinder-hero.tsx.
                'sizes' => '(min-width: 1024px) 600px, 100vw',
            ] : null);
    }

    public function event(string $slug): Response
    {
        $this->ensureMainEvent($slug);

        $props = $this->demo->event();

        return Inertia::render('public/events/show', $props)
            ->withViewData('preloadImage', isset($props['event']) ? [
                ...$props['event']['cover'],
                // Debe coincidir con sizes de la portada en events/show.tsx.
                'sizes' => '(min-width: 1024px) 800px, 100vw',
            ] : null);
    }

    public function results(Request $request, string $slug): Response
    {
        $this->ensureMainEvent($slug);

        $bib = preg_replace('/\D/', '', (string) $request->query('dorsal', '')) ?? '';

        return Inertia::render('public/events/results', $this->demo->results(ltrim($bib, '0')));
    }

    public function photographerDashboard(): Response
    {
        return Inertia::render('photographer/dashboard', [
            ...$this->demo->photographerDashboard(),
            'auth' => DemoData::demoAuth(),
        ]);
    }

    public function photographerUploads(): Response
    {
        return Inertia::render('photographer/uploads', [
            ...$this->demo->photographerUploads(),
            'auth' => DemoData::demoAuth(),
        ]);
    }

    private function ensureMainEvent(string $slug): void
    {
        abort_unless($slug === DemoCatalog::mainEvent()['slug'], 404);
    }
}
