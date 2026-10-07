<?php

namespace App\Support;

use Imagick;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;

/**
 * Utilidades de Intervention Image compartidas por los procesos de imágenes.
 */
class Images
{
    /** Calidad WebP: la nitidez es el producto, así que no se comprime de más. */
    public const int QUALITY_LARGE = 86;

    public const int QUALITY_SMALL = 80;

    /**
     * Imagick respeta los perfiles de color y gira según el EXIF al decodificar.
     */
    public static function manager(): ImageManagerInterface
    {
        return ImageManager::usingDriver(Driver::class);
    }

    /**
     * Quita EXIF y XMP de los derivados públicos (cámara, GPS), pero conserva
     * el perfil ICC (sRGB) para que los colores no se laven.
     */
    public static function stripMetadataKeepingProfile(ImageInterface $image): void
    {
        $native = $image->core()->native();

        if (! $native instanceof Imagick) {
            return;
        }

        $profiles = $native->getImageProfiles('icc', true);
        $native->stripImage();

        if (isset($profiles['icc'])) {
            $native->profileImage('icc', $profiles['icc']);
        }
    }
}
