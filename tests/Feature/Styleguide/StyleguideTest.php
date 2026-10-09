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
    ['/styleguide/fotografo', 'photographer/dashboard', 'balances'],
]);

test('the uploader demo was replaced by the real uploader', function () {
    asLocal();

    $this->get('/styleguide/fotografo/subir')->assertNotFound();
});

test('the home and event demos were replaced by the real pages', function (string $uri) {
    asLocal();

    $this->get($uri)->assertNotFound();
})->with([
    '/styleguide/inicio',
    '/styleguide/eventos/media-maraton-del-meta-2026',
    '/styleguide/eventos/media-maraton-del-meta-2026/resultados?dorsal=612',
]);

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
