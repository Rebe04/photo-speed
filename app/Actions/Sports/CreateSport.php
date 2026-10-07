<?php

namespace App\Actions\Sports;

use App\Models\Sport;
use Illuminate\Support\Str;

/**
 * El admin agrega un deporte a la lista. El slug sale del nombre y queda
 * fijo aunque luego se renombre.
 */
class CreateSport
{
    public function handle(string $name): Sport
    {
        $base = Str::slug($name, language: 'es');
        $slug = $base;
        $suffix = 2;

        while (Sport::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        $sport = new Sport(['name' => $name]);
        $sport->slug = $slug;
        $sport->save();

        return $sport;
    }
}
