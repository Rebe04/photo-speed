<?php

namespace App\Actions\Home;

use App\Models\HomeImage;
use App\Support\HomeImages;
use App\Support\Media;

/**
 * Quita una foto del inicio (1.24) con su original y sus versiones. Si era
 * la del hero o la de «Así de rápido», el bloque vuelve a su respaldo.
 */
class DeleteHomeImage
{
    public function handle(HomeImage $image): void
    {
        $files = HomeImages::filesOf($image);

        $image->delete();

        Media::disk()->delete($files);
    }
}
