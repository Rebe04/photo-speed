<?php

namespace App\Support;

use App\Models\Photo;
use Illuminate\Support\Facades\Lang;

/**
 * Una foto del evento como la ve el público (1.12), con la forma del tipo
 * EventPhoto de React (resources/js/types/media.ts).
 *
 * Solo lleva las vistas previas con marca de agua: nunca el thumb (no tiene
 * marca), la versión para OCR ni el original, que es solo de quien la compró.
 * Necesita `photographer.photographerProfile` cargado.
 */
class PublicPhoto
{
    /**
     * @return array{id: int, alt: string, exif: array<string, mixed>, image: array<string, mixed>}
     */
    public static function present(Photo $photo, string $eventName): array
    {
        $author = $photo->photographer->photographerProfile->display_name ?? $photo->photographer->name;
        $alt = Lang::get('Photo of :event by :photographer', ['event' => $eventName, 'photographer' => $author]);
        $exif = $photo->exif ?? [];

        return [
            'id' => $photo->id,
            'alt' => $alt,
            'exif' => [
                'aperture' => $exif['aperture'] ?? null,
                'shutter' => $exif['shutter'] ?? null,
                'iso' => $exif['iso'] ?? null,
                'focalLength' => $exif['focalLength'] ?? null,
                'camera' => $exif['camera'] ?? null,
                'lens' => $exif['lens'] ?? null,
                'takenAt' => $exif['takenAt'] ?? null,
            ],
            'image' => self::picture($photo, $alt, $author),
        ];
    }

    /**
     * La foto en grande en las órdenes, Mis compras y las fotos vendidas
     * (tarea 1.30): la misma vista previa con marca de agua, así que verla
     * no entrega la foto ni cuenta como descarga. Null si la foto todavía no
     * tiene vistas previas.
     *
     * @return array{id: int, alt: string, exif: array<string, mixed>, image: array<string, mixed>}|null
     */
    public static function viewOf(Photo $photo, string $eventName): ?array
    {
        return $photo->preview_path === null ? null : self::present($photo, $eventName);
    }

    /**
     * Las vistas previas como srcset. Se nombran por su lado largo; el
     * srcset necesita su ancho.
     *
     * @return array{src: string, srcSet: string, width: int, height: int, maxWidth: int, alt: string, credit: array{author: string}}
     */
    private static function picture(Photo $photo, string $alt, string $author): array
    {
        $width = (int) $photo->width;
        $height = (int) $photo->height;
        $longSide = max($width, $height, 1);
        $disk = Media::disk();
        $sources = [];

        foreach (EventPhoto::previewSizesFor($longSide) as $size) {
            $sources[(int) round($width * min(1, $size / $longSide))] = $disk->url(EventPhoto::previewPath((string) $photo->preview_path, $size));
        }

        $widths = array_keys($sources);

        return [
            // La mediana: una vista previa que no pese de más si el navegador no usa el srcset.
            'src' => $sources[$widths[intdiv(count($widths) - 1, 2)]],
            'srcSet' => implode(', ', array_map(fn (int $w, string $url): string => "{$url} {$w}w", $widths, $sources)),
            'width' => $width,
            'height' => $height,
            'maxWidth' => max($widths),
            'alt' => $alt,
            'credit' => ['author' => $author],
        ];
    }
}
