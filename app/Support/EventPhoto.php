<?php

namespace App\Support;

/**
 * Rutas de las fotos de un evento en el disco de medios.
 *
 * - Original (lo escribe el navegador con URL prefirmada; privado):
 *   events/{event}/photos/{photographer}/originals/{uuid}.jpg
 */
class EventPhoto
{
    /** Peso máximo de un original. Un JPEG de 45 MP en máxima calidad pesa unos 25 MB. */
    public const int MAX_BYTES = 40 * 1024 * 1024;

    /** Archivos por pedido de URLs prefirmadas. */
    public const int BATCH_SIZE = 50;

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
}
