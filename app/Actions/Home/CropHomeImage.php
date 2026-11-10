<?php

namespace App\Actions\Home;

use App\Enums\CoverStatus;
use App\Jobs\ProcessHomeImage;
use App\Models\HomeImage;
use Illuminate\Support\Str;

/**
 * Nuevo recorte de una foto del inicio (1.24): se vuelven a generar sus
 * versiones desde el original. Mientras tanto el inicio sigue con el
 * recorte anterior. El recuadro del dorsal se marcó sobre la foto
 * recortada, así que se borra.
 */
class CropHomeImage
{
    /**
     * @param  list<float>  $crop  [izquierda, arriba, ancho, alto] en fracciones del original
     */
    public function handle(HomeImage $image, array $crop): void
    {
        $image->forceFill([
            'crop' => $crop,
            'bib_box' => null,
            'status' => CoverStatus::Processing,
            'processing_token' => Str::random(32),
        ])->save();

        ProcessHomeImage::dispatch($image, (string) $image->processing_token);
    }
}
