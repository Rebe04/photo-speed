<?php

namespace App\Actions\Events;

use App\Enums\CoverStatus;
use App\Jobs\ProcessEventCover;
use App\Models\Event;
use App\Support\EventCover;
use App\Support\Media;
use Illuminate\Validation\ValidationException;

/**
 * El navegador avisa que terminó de subir la portada. Se comprueba que el
 * archivo exista y no pese de más, y se encola su procesamiento. Mientras
 * tanto el evento conserva la portada anterior, si tenía.
 */
class ConfirmCoverUpload
{
    /**
     * @throws ValidationException si el archivo no está o pesa de más.
     */
    public function handle(Event $event, string $path): void
    {
        $disk = Media::disk();

        if (! $disk->exists($path)) {
            throw ValidationException::withMessages([
                'cover' => __('We could not find the uploaded cover. Try again.'),
            ]);
        }

        if ($disk->size($path) > EventCover::MAX_BYTES) {
            $disk->delete($path);

            throw ValidationException::withMessages([
                'cover' => __('The cover can weigh up to :size MB.', ['size' => EventCover::MAX_BYTES / 1024 / 1024]),
            ]);
        }

        $event->forceFill([
            'cover_status' => CoverStatus::Processing,
            'cover_upload_path' => $path,
        ])->save();

        ProcessEventCover::dispatch($event, $path);
    }
}
