<?php

use App\Actions\Events\GenerateEventSlug;
use App\Models\Event;
use Carbon\CarbonImmutable;

function slugFor(string $name, string $date = '2026-10-04', ?int $ignore = null): string
{
    return app(GenerateEventSlug::class)->handle($name, CarbonImmutable::parse($date), $ignore);
}

test('the slug is the name plus the year, without accents', function () {
    expect(slugFor('Media Maratón del Meta'))->toBe('media-maraton-del-meta-2026');
});

test('the year is not repeated when the name already ends with it', function () {
    expect(slugFor('Media Maratón del Meta 2026'))->toBe('media-maraton-del-meta-2026');
});

test('a taken slug gets a numeric suffix', function () {
    Event::factory()->create(['slug' => 'media-maraton-del-meta-2026']);
    Event::factory()->create(['slug' => 'media-maraton-del-meta-2026-2']);

    expect(slugFor('Media Maratón del Meta'))->toBe('media-maraton-del-meta-2026-3');
});

test('an event keeps its own slug when it is regenerated', function () {
    $event = Event::factory()->create(['slug' => 'media-maraton-del-meta-2026']);

    expect(slugFor('Media Maratón del Meta', ignore: $event->id))->toBe('media-maraton-del-meta-2026');
});

test('very long names are cut without a trailing dash', function () {
    $slug = slugFor(str_repeat('Carrera muy larga ', 20));

    expect(strlen($slug))->toBeLessThanOrEqual(120)
        ->and($slug)->not->toEndWith('-');
});
