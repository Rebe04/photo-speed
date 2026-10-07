<?php

namespace App\Actions\Events;

use App\Models\Event;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Slug público del evento: el nombre más el año de la fecha
 * («media-maraton-del-meta-2026»), con sufijo si ya existe. Si el nombre ya
 * termina en el año, no se repite.
 */
class GenerateEventSlug
{
    private const int MAX_BASE_LENGTH = 120;

    public function handle(string $name, CarbonInterface $date, ?int $ignoreEventId = null): string
    {
        $year = (string) $date->year;
        $base = Str::slug($name, language: 'es');

        if (! str_ends_with($base, "-{$year}") && $base !== $year) {
            $base = ltrim("{$base}-{$year}", '-');
        }

        $base = rtrim(Str::substr($base, 0, self::MAX_BASE_LENGTH), '-');
        $slug = $base;
        $suffix = 2;

        while ($this->taken($slug, $ignoreEventId)) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    private function taken(string $slug, ?int $ignoreEventId): bool
    {
        return Event::query()
            ->where('slug', $slug)
            ->when($ignoreEventId !== null, fn ($query) => $query->whereKeyNot($ignoreEventId))
            ->exists();
    }
}
