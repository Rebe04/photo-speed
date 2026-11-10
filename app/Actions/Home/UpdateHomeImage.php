<?php

namespace App\Actions\Home;

use App\Models\HomeImage;

/**
 * Textos de una foto del inicio (1.24): la descripción, el crédito y lo
 * propio de su bloque (pie y exposición del hero, dorsal de «Así de rápido»,
 * deporte de «Instantes»).
 */
class UpdateHomeImage
{
    /**
     * @param  array<string, mixed>  $attributes  validados por UpdateHomeImageRequest
     */
    public function handle(HomeImage $image, array $attributes): void
    {
        $image->fill($attributes)->save();
    }
}
