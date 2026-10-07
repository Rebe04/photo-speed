<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Support\EventCover;
use App\Support\Media;
use Illuminate\Support\Str;

/**
 * URL prefirmada para que el navegador suba la portada directo al disco de
 * medios. El servidor no recibe el archivo: solo la confirmación
 * (ConfirmCoverUpload).
 */
class CreateCoverUpload
{
    private const int EXPIRATION_MINUTES = 15;

    /**
     * @return array{path: string, url: string, headers: array<string, mixed>}
     */
    public function handle(Event $event, string $contentType): array
    {
        $path = EventCover::uploadPath($event, (string) Str::uuid(), EventCover::MIME_TYPES[$contentType]);

        ['url' => $url, 'headers' => $headers] = Media::disk()->temporaryUploadUrl(
            $path,
            now()->addMinutes(self::EXPIRATION_MINUTES),
            ['ContentType' => $contentType],
        );

        return ['path' => $path, 'url' => $url, 'headers' => $headers];
    }
}
