<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Disco de los archivos de la plataforma (portadas y, desde la 1.7, fotos).
 * En producción es `spaces`; en local, sin credenciales de Spaces, puede ser
 * `media_local` (config/photospeed.php).
 */
class Media
{
    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    public static function diskName(): string
    {
        return (string) config('photospeed.media_disk');
    }

    /**
     * Si es el disco local de desarrollo y no Spaces.
     */
    public static function isLocal(): bool
    {
        return config('filesystems.disks.'.self::diskName().'.driver') === 'local';
    }
}
