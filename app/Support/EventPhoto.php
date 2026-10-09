<?php

namespace App\Support;

/**
 * Rutas de las fotos de un evento en el disco de medios.
 *
 * - Original (lo escribe el navegador con URL prefirmada; privado):
 *   events/{event}/photos/{photographer}/originals/{uuid}.jpg
 * - Versiones públicas (las escribe ProcessPhotoJob), con
 *   base = events/{event}/photos/{photographer}/{uuid}:
 *   thumb sin marca de agua en {base}-thumb.webp (thumb_path) y vista previa
 *   con marca de agua en {base}-{lado largo}.webp (preview_path = base).
 * - Versión para leer dorsales, sin marca de agua (privada):
 *   events/{event}/photos/{photographer}/ocr/{uuid}.jpg (ocr_path)
 */
class EventPhoto
{
    /** Peso máximo de un original. Un JPEG de 45 MP en máxima calidad pesa unos 25 MB. */
    public const int MAX_BYTES = 40 * 1024 * 1024;

    /** Archivos por pedido de URLs prefirmadas. */
    public const int BATCH_SIZE = 50;

    /** Lado corto del thumb, sin marca de agua (el que ve el fotógrafo). */
    public const int THUMB_SIZE = 400;

    /**
     * Lado largo de cada vista previa con marca de agua. La mayor no pasa de
     * 1200 px: es pública y no debe servir como sustituto del original.
     *
     * @var list<int>
     */
    public const array PREVIEW_SIZES = [480, 800, 1200];

    /** Lado largo de la versión para leer dorsales (1.10): no se manda el original a la IA. */
    public const int OCR_SIZE = 1920;

    /** @var array<string, string> tipo MIME => extensión */
    public const array MIME_TYPES = [
        'image/jpeg' => 'jpg',
    ];

    public static function originalsDirectory(int $eventId, int $photographerId): string
    {
        return "events/{$eventId}/photos/{$photographerId}/originals";
    }

    public static function originalPath(int $eventId, int $photographerId, string $uuid): string
    {
        return self::originalsDirectory($eventId, $photographerId)."/{$uuid}.jpg";
    }

    /**
     * Una ruta es válida solo si es de este evento y este fotógrafo y tiene
     * la forma que genera originalPath(): así nadie confirma un archivo ajeno.
     */
    public static function isOriginalPathFor(int $eventId, int $photographerId, string $path): bool
    {
        $pattern = '#^'.preg_quote(self::originalsDirectory($eventId, $photographerId), '#')
            .'/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg$#';

        return preg_match($pattern, $path) === 1;
    }

    /**
     * Base de las versiones públicas, con el mismo uuid del original.
     */
    public static function derivativeBase(string $originalPath): string
    {
        return preg_replace('#/originals/([^/]+)\.jpg$#', '/$1', $originalPath) ?? $originalPath;
    }

    public static function thumbPath(string $base): string
    {
        return "{$base}-thumb.webp";
    }

    public static function previewPath(string $base, int $size): string
    {
        return "{$base}-{$size}.webp";
    }

    public static function ocrPath(string $originalPath): string
    {
        return str_replace('/originals/', '/ocr/', $originalPath);
    }

    /**
     * Ancho en píxeles de la versión para OCR de una foto de este tamaño: la
     * versión se reduce a 1920 px de lado largo, nunca se agranda.
     */
    public static function ocrWidth(int $width, int $height): float
    {
        return $width * min(1, self::OCR_SIZE / max($width, $height, 1));
    }

    /**
     * Lados largos de las vistas previas de una foto: las que no superan el
     * original o, si es más pequeño que todas, una de su tamaño.
     *
     * @return non-empty-list<int>
     */
    public static function previewSizesFor(int $longSide): array
    {
        $sizes = array_values(array_filter(self::PREVIEW_SIZES, fn (int $size): bool => $size <= $longSide));

        return $sizes === [] ? [$longSide] : $sizes;
    }
}
