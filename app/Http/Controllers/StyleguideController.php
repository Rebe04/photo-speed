<?php

namespace App\Http\Controllers;

use App\Support\Demo\DemoData;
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

    public function photographerDashboard(): Response
    {
        return Inertia::render('photographer/dashboard', [
            ...$this->demo->photographerDashboard(),
            'auth' => DemoData::demoAuth(),
        ]);
    }
}
