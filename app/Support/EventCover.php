<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Facades\Lang;

/**
 * Rutas y versiones de la portada de un evento en el disco de medios.
 *
 * - Subida (la escribe el navegador con URL prefirmada):
 *   events/{id}/cover/uploads/{uuid}.{ext}
 * - Versiones WebP públicas (las escribe ProcessEventCover):
 *   {cover_path}-{ancho}.webp, con cover_path = events/{id}/cover/{token}
 */
class EventCover
{
    /** Anchos de las versiones; solo se generan los que no superan el original. */
    public const array WIDTHS = [360, 540, 720, 1080, 1440];

    /** Ancho mínimo del original: con menos, la portada se ve pixelada en escritorio. */
    public const int MIN_WIDTH = 1200;

    /** Peso máximo del archivo subido. */
    public const int MAX_BYTES = 20 * 1024 * 1024;

    /** @var array<string, string> tipo MIME => extensión */
    public const array MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public static function directory(Event $event): string
    {
        return "events/{$event->id}/cover";
    }

    public static function uploadPath(Event $event, string $uuid, string $extension): string
    {
        return self::directory($event)."/uploads/{$uuid}.{$extension}";
    }

    /**
     * Una ruta de subida es válida solo si es de este evento y tiene la forma
     * que genera uploadPath(): así nadie confirma un archivo ajeno.
     */
    public static function isUploadPathFor(Event $event, string $path): bool
    {
        $extensions = implode('|', array_unique(self::MIME_TYPES));
        $pattern = '#^'.preg_quote(self::directory($event), '#')
            .'/uploads/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(?:'.$extensions.')$#';

        return preg_match($pattern, $path) === 1;
    }

    public static function variantPath(string $base, int $width): string
    {
        return "{$base}-{$width}.webp";
    }

    /**
     * @return list<int>
     */
    public static function widthsFor(int $originalWidth): array
    {
        return array_values(array_filter(self::WIDTHS, fn (int $width): bool => $width <= $originalWidth));
    }

    /**
     * Portada lista para el tipo Picture de React (resources/js/types/media.ts),
     * o null si el evento no tiene.
     *
     * @return array{src: string, srcSet: string, width: int, height: int, maxWidth: int, alt: string, credit: array{author: string}}|null
     */
    public static function picture(Event $event): ?array
    {
        if ($event->cover_path === null || $event->cover_width === null || $event->cover_height === null) {
            return null;
        }

        $widths = self::widthsFor($event->cover_width);

        if ($widths === []) {
            return null;
        }

        $disk = Media::disk();
        $base = $event->cover_path;

        return [
            'src' => $disk->url(self::variantPath($base, $widths[0])),
            'srcSet' => implode(', ', array_map(
                fn (int $width): string => $disk->url(self::variantPath($base, $width))." {$width}w",
                $widths,
            )),
            'width' => $event->cover_width,
            'height' => $event->cover_height,
            'maxWidth' => $widths[array_key_last($widths)],
            'alt' => Lang::get('Cover of :event', ['event' => $event->name]),
            'credit' => ['author' => (string) $event->cover_credit],
        ];
    }
}
