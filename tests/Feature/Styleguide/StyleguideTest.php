<?php

use Inertia\Testing\AssertableInertia as Assert;

/**
 * /styleguide y las pantallas de muestra solo existen en el entorno local.
 * Las pruebas no dependen de que las fotos de la demo estén generadas.
 */
function asLocal(): void
{
    app()['env'] = 'local';
}

test('the styleguide is not found outside the local environment', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/styleguide',
    '/styleguide/inicio',
    '/styleguide/eventos/media-maraton-del-meta-2026',
    '/styleguide/eventos/media-maraton-del-meta-2026/resultados?dorsal=612',
    '/styleguide/fotografo',
]);

test('the styleguide pages render in the local environment', function (string $uri, string $component, string $prop) {
    asLocal();

    $this->get($uri)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->has($prop));
})->with([
    ['/styleguide', 'styleguide/index', 'demo'],
    ['/styleguide/inicio', 'welcome', 'events'],
    ['/styleguide/eventos/media-maraton-del-meta-2026', 'public/events/show', 'demo'],
    ['/styleguide/eventos/media-maraton-del-meta-2026/resultados?dorsal=612', 'public/events/results', 'demo'],
    ['/styleguide/fotografo', 'photographer/dashboard', 'balances'],
]);

test('the uploader demo was replaced by the real uploader', function () {
    asLocal();

    $this->get('/styleguide/fotografo/subir')->assertNotFound();
});

test('an unknown demo event is not found', function () {
    asLocal();

    $this->get('/styleguide/eventos/otro-evento')->assertNotFound();
});

test('the results page keeps only the digits of the bib', function () {
    asLocal();

    $this->get('/styleguide/eventos/media-maraton-del-meta-2026/resultados?dorsal=0612abc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('bib', '612'));
});

test('the photographer demo shows a sample user without signing in', function () {
    asLocal();

    $this->get('/styleguide/fotografo')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.name', 'Esteban Benítez')
            ->where('auth.roles', ['athlete', 'photographer']));
});

test('the demo build command refuses to run outside the local environment', function () {
    $this->artisan('demo:build')
        ->expectsOutputToContain('solo se genera en el entorno local')
        ->assertFailed();
});
