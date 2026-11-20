<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Str;

/**
 * Los comprobantes de transferencia de los paquetes de fotos patrocinados
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b): privados, en el disco de
 * medios, en una carpeta por evento. Solo los ve el superadmin, con un
 * enlace temporal.
 */
final class SponsorReceipts
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /** @var array<string, string> tipo => extensión */
    public const array MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public static function newPath(Event $event, string $contentType): string
    {
        return 'sponsor-receipts/'.$event->id.'/'.Str::uuid().'.'.self::MIME_TYPES[$contentType];
    }

    /**
     * Si la ruta es un comprobante de ese evento: el organizador no manda la
     * ruta de otro archivo.
     */
    public static function belongsTo(string $path, Event $event): bool
    {
        return preg_match('#^sponsor-receipts/'.$event->id.'/[0-9a-f-]{36}\.(jpg|png|webp|pdf)$#', $path) === 1;
    }
}
