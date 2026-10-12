<?php

namespace App\Actions\Purchases;

use App\Models\Photo;
use App\Support\Media;

/**
 * La descarga de una foto comprada (docs/ESPECIFICACION.md §4.3, tarea
 * 1.16): una URL temporal del original, que se baja como archivo. Quien la
 * pide ya pasó por la fórmula de acceso (PhotoAccess).
 */
class DownloadPhoto
{
    public function handle(Photo $photo): string
    {
        $photo->loadMissing('event');
        $filename = "{$photo->event->slug}-{$photo->id}.jpg";

        return Media::disk()->temporaryUrl(
            $photo->original_path,
            now()->addMinutes((int) config('photospeed.download_minutes')),
            ['ResponseContentDisposition' => "attachment; filename=\"{$filename}\""],
        );
    }
}
