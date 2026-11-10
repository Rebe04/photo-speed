<?php

namespace App\Support;

use App\Models\HomeImage;

/**
 * Rutas, límites y versiones de las fotos del inicio en el disco de medios
 * (gestor de contenidos, 1.24).
 *
 * - Original (lo sube el navegador con URL prefirmada, queda privado):
 *   home/originals/{uuid}.{ext}
 * - Versiones WebP públicas, ya recortadas (ProcessHomeImage):
 *   {path}-{ancho}.webp, con path = home/{token}
 */
class HomeImages
{
    public const string DIRECTORY = 'home';

    /** Anchos de las versiones; solo se generan los que no superan la foto recortada. */
    public const array WIDTHS = [360, 540, 720, 1080, 1440, 2000];

    /** Ancho mínimo del original, como el de las portadas. */
    public const int MIN_WIDTH = 1200;

    /** Ancho mínimo de la foto ya recortada: con menos se ve pixelada. */
    public const int MIN_CROPPED_WIDTH = 720;

    public const int MAX_BYTES = 25 * 1024 * 1024;

    /** Fotos de «Instantes». */
    public const int MAX_MOMENTS = 12;

    /** Diferencia aceptada entre la proporción del recorte y la del bloque. */
    public const float ASPECT_TOLERANCE = 0.02;

    /** @var array<string, string> tipo MIME => extensión */
    public const array MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function originalPath(string $uuid, string $extension): string
    {
        return self::DIRECTORY."/originals/{$uuid}.{$extension}";
    }

    /**
     * Solo se confirma una ruta con la forma que genera originalPath(): así
     * nadie confirma un archivo ajeno.
     */
    public static function isOriginalPath(string $path): bool
    {
        $extensions = implode('|', array_unique(self::MIME_TYPES));

        return preg_match(
            '#^'.self::DIRECTORY.'/originals/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:'.$extensions.')$#',
            $path,
        ) === 1;
    }

    public static function variantPath(string $base, int $width): string
    {
        return "{$base}-{$width}.webp";
    }

    /**
     * @return list<int>
     */
    public static function widthsFor(int $width): array
    {
        return array_values(array_filter(self::WIDTHS, fn (int $candidate): bool => $candidate <= $width));
    }

    /**
     * Las versiones de una base, para borrarlas.
     *
     * @return list<string>
     */
    public static function variantsOf(string $base): array
    {
        return array_map(fn (int $width): string => self::variantPath($base, $width), self::WIDTHS);
    }

    /**
     * Todos los archivos de una foto del inicio: el original y sus versiones.
     *
     * @return list<string>
     */
    public static function filesOf(HomeImage $image): array
    {
        return [$image->original_path, ...($image->path !== null ? self::variantsOf($image->path) : [])];
    }

    /**
     * Recorte por defecto: el más grande con la proporción del bloque,
     * centrado. Null si el bloque no recorta.
     *
     * @return list<float>|null [izquierda, arriba, ancho, alto] en fracciones
     */
    public static function defaultCrop(?float $aspect, int $width, int $height): ?array
    {
        if ($aspect === null) {
            return null;
        }

        if ($width / $height > $aspect) {
            $fraction = ($height * $aspect) / $width;

            return [(1 - $fraction) / 2, 0.0, $fraction, 1.0];
        }

        $fraction = ($width / $aspect) / $height;

        return [0.0, (1 - $fraction) / 2, 1.0, $fraction];
    }

    /**
     * La foto lista para el tipo Picture de React (resources/js/types/media.ts),
     * o null si todavía no tiene versiones.
     *
     * @return array{src: string, srcSet: string, width: int, height: int, maxWidth: int, alt: string, credit: array{author: string}, sport?: string}|null
     */
    public static function picture(HomeImage $image): ?array
    {
        if ($image->path === null || $image->width === null || $image->height === null) {
            return null;
        }

        $widths = self::widthsFor($image->width);

        if ($widths === []) {
            return null;
        }

        $disk = Media::disk();

        return [
            'src' => $disk->url(self::variantPath($image->path, $widths[min(3, count($widths) - 1)])),
            'srcSet' => implode(', ', array_map(
                fn (int $width): string => $disk->url(self::variantPath($image->path, $width))." {$width}w",
                $widths,
            )),
            'width' => $image->width,
            'height' => $image->height,
            'maxWidth' => $widths[array_key_last($widths)],
            'alt' => (string) $image->alt,
            'credit' => ['author' => (string) $image->credit_author],
            ...(filled($image->sport) ? ['sport' => (string) $image->sport] : []),
        ];
    }
}
