<?php

namespace App\Http\Controllers;

use App\Support\Demo\DemoData;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Guía de estilo con datos de ejemplo (solo en local).
 */
class StyleguideController extends Controller
{
    public function __construct(private readonly DemoData $demo) {}

    public function index(): Response
    {
        return Inertia::render('styleguide/index', $this->demo->styleguide());
    }
}
