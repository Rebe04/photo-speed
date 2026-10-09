<?php

use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Models\Sport;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * El hero, «Así de rápido» e «Instantes» salen del archivo de contenido
 * provisional (PHOTOSPEED_HOME_CONTENT); los eventos, el contador y el
 * precio de la foto, de los eventos publicados (1.12).
 */
beforeEach(function () {
    config()->set('photospeed.home_content', null);
});

/**
 * @param  array<string, mixed>|string  $content
 */
function homeContent(array|string $content): string
{
    $path = tempnam(sys_get_temp_dir(), 'home').'.json';
    file_put_contents($path, is_string($content) ? $content : json_encode($content));
    config()->set('photospeed.home_content', $path);

    return $path;
}

/**
 * @return array<string, mixed>
 */
function samplePicture(string $src, array $overrides = []): array
{
    return [
        'src' => $src,
        'srcSet' => "{$src} 1080w",
        'width' => 1080,
        'height' => 1620,
        'maxWidth' => 1080,
        'alt' => 'Atleta cruzando la meta',
        'credit' => ['author' => 'Esteban Benítez'],
        ...$overrides,
    ];
}

test('without content the home page shows its fallbacks and no sample data', function () {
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

test('the home page reads the hero, how it works and moments from the content file', function () {
    homeContent([
        'hero' => [
            'image' => samplePicture('/media/hero.webp'),
            'exposure' => 'f/3.5 · 1/320 s · ISO 500 · 85 mm',
            'focal' => [0.46, 0.55],
            'caption' => 'Media Maratón del Meta · 4 de octubre',
        ],
        'how' => [
            'image' => samplePicture('/media/bib.webp'),
            'bib' => '2381',
            'bibBox' => [0.37, 0.71, 0.25, 0.21],
        ],
        'moments' => [samplePicture('/media/a.webp'), samplePicture('/media/b.webp')],
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<link rel="preload" as="image" href="/media/hero.webp"', escape: false)
        ->assertSee('fetchpriority="high"', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero.image.src', '/media/hero.webp')
            ->where('hero.image.credit.author', 'Esteban Benítez')
            ->where('hero.exposure', 'f/3.5 · 1/320 s · ISO 500 · 85 mm')
            ->where('hero.focal', [0.46, 0.55])
            ->where('hero.caption', 'Media Maratón del Meta · 4 de octubre')
            ->where('how.bib', '2381')
            ->where('how.bibBox', [0.37, 0.71, 0.25, 0.21])
            ->has('moments', 2)
            ->where('events', []));
});

test('incomplete pieces of the content fall back without breaking the page', function () {
    homeContent([
        'hero' => ['image' => samplePicture('/media/hero.webp', ['credit' => ['author' => '']])],
        'how' => ['image' => samplePicture('/media/bib.webp'), 'bib' => '2381', 'bibBox' => [0.5, 2]],
        'moments' => [
            samplePicture('/media/a.webp', ['srcSet' => null, 'maxWidth' => null]),
            samplePicture('/media/b.webp', ['alt' => '']),
            samplePicture('/media/c.webp', ['width' => 0]),
            'no es una foto',
        ],
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero', null)
            ->where('how.bibBox', null)
            ->has('moments', 1)
            ->where('moments.0.srcSet', '/media/a.webp 1080w')
            ->where('moments.0.maxWidth', 1080));
});

test('a missing or invalid content file leaves the fallbacks in place', function (string $content) {
    $path = homeContent($content);

    if ($content === 'missing') {
        unlink($path);
    }

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero', null)
            ->where('how', null)
            ->where('moments', []));
})->with(['invalid json' => '{"hero": ', 'not an object' => '"texto"', 'missing' => 'missing']);

test('the home counter stays hidden while there are no photos', function () {
    config()->set('photospeed.show_home_stats', true);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('stats', null));
});

test('the home page lists the published events with a link to their page', function () {
    $sport = Sport::factory()->create(['name' => 'Ciclismo']);
    $recent = Event::factory()->published(['photo_price' => 9000])->create([
        'name' => 'Clásica del Llano',
        'sport_id' => $sport->id,
        'event_date' => now()->addMonth()->toDateString(),
    ]);
    $older = Event::factory()->published(['photo_price' => 15000])->create([
        'event_date' => now()->addWeek()->toDateString(),
    ]);
    // Un borrador no aparece ni cuenta para el precio más bajo.
    Event::factory()->withRules(['photo_price' => 2000])->create();
    $enrollment = EventPhotographer::factory()->create(['event_id' => $recent->id]);
    Photo::factory()->ready()->uploadedBy($enrollment)->count(2)->create();
    Photo::factory()->processed()->uploadedBy($enrollment)->create();

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('events', 2)
            ->where('events.0.slug', $recent->slug)
            ->where('events.0.name', 'Clásica del Llano')
            ->where('events.0.sport', 'Ciclismo')
            ->where('events.0.photoCount', 2)
            ->where('events.0.url', route('events.show', $recent))
            ->whereNot('events.0.cover', null)
            ->where('events.1.slug', $older->slug)
            ->where('photoPrice', 9000));
});

test('the home counter shows the photos for sale and the published events', function () {
    config()->set('photospeed.show_home_stats', true);
    $event = Event::factory()->published()->create();
    Event::factory()->published()->create();
    Event::factory()->create();
    $enrollment = EventPhotographer::factory()->create(['event_id' => $event->id]);
    Photo::factory()->ready()->uploadedBy($enrollment)->count(3)->create();
    Photo::factory()->processed()->uploadedBy($enrollment)->create();

    $this->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page->where('stats', ['photos' => 3, 'events' => 2]));
});
