<?php

namespace App\Actions\Home;

use App\Support\HomeImages;
use App\Support\Media;
use Illuminate\Support\Str;

/**
 * URL prefirmada para que el navegador suba una foto del inicio directo al
 * disco de medios (1.24). El servidor solo recibe la confirmación
 * (ConfirmHomeImageUpload).
 */
class CreateHomeImageUpload
{
    private const int EXPIRATION_MINUTES = 15;

    /**
     * @return array{path: string, url: string, headers: array<string, mixed>}
     */
    public function handle(string $contentType): array
    {
        $path = HomeImages::originalPath((string) Str::uuid(), HomeImages::MIME_TYPES[$contentType]);

        ['url' => $url, 'headers' => $headers] = Media::disk()->temporaryUploadUrl(
            $path,
            now()->addMinutes(self::EXPIRATION_MINUTES),
            ['ContentType' => $contentType],
        );

        return ['path' => $path, 'url' => $url, 'headers' => $headers];
    }
}
