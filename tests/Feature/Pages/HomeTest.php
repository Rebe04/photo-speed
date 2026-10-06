<?php

use Inertia\Testing\AssertableInertia as Assert;

/**
 * El inicio real usa el diseño de /styleguide/inicio, pero nunca sus datos
 * de ejemplo: las secciones dinámicas leen de fuentes que hoy están vacías.
 */
test('the home page renders its empty sources without sample data', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('/demo/', escape: false)
        ->assertDontSee('rel="preload" as="image"', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('hero', null)
            ->where('events', [])
            ->where('how', null)
            ->where('moments', [])
            ->where('stats', null)
            ->where('photoPrice', null));
});

test('the home hero uses the configured photo and preloads it', function () {
    config()->set('photospeed.hero', [
        ...config('photospeed.hero'),
        'src' => '/brand/hero.webp',
        'srcset' => '/brand/hero-800.webp 800w, /brand/hero.webp 1600w',
        'alt' => 'Atleta cruzando la meta',
        'credit' => 'Esteban Benítez',
        'exposure' => 'f/3.5 · 1/320 s · ISO 500 · 85 mm',
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<link rel="preload" as="image" href="/brand/hero.webp"', escape: false)
        ->assertSee('fetchpriority="high"', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero.image.src', '/brand/hero.webp')
            ->where('hero.image.srcSet', '/brand/hero-800.webp 800w, /brand/hero.webp 1600w')
            ->where('hero.image.credit.author', 'Esteban Benítez')
            ->where('hero.exposure', 'f/3.5 · 1/320 s · ISO 500 · 85 mm'));
});

test('a configured hero photo without credit falls back to the empty viewfinder', function () {
    config()->set('photospeed.hero', [
        ...config('photospeed.hero'),
        'src' => '/brand/hero.webp',
        'alt' => 'Atleta cruzando la meta',
        'credit' => null,
    ]);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('hero', null));
});

test('the home counter stays hidden while there are no photos', function () {
    config()->set('photospeed.show_home_stats', true);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('stats', null));
});
