<?php

namespace App\Jobs;

use App\Enums\CoverStatus;
use App\Models\Event;
use App\Support\EventCover;
use App\Support\Images;
use App\Support\Media;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\DecoderException;
use Throwable;

/**
 * Genera las versiones WebP públicas de la portada que el organizador subió
 * directo al disco de medios (ConfirmCoverUpload).
 *
 * Es idempotente: si mientras tanto llegó otra portada, esta subida ya no
 * cuenta y solo se borra. Un archivo que no es imagen, o que es muy pequeño,
 * deja la portada en `failed` sin reintentos; la anterior se conserva.
 */
#[DeleteWhenMissingModels]
class ProcessEventCover implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public Event $event, public string $uploadPath)
    {
        $this->onQueue('images');
    }

    public function handle(): void
    {
        $disk = Media::disk();
        $event = $this->event->fresh();

        if ($event === null || $event->cover_upload_path !== $this->uploadPath) {
            $disk->delete($this->uploadPath);

            return;
        }

        try {
            $original = Images::manager()->decodeBinary((string) $disk->get($this->uploadPath));
        } catch (DecoderException) {
            $this->markFailed($event);

            return;
        }

        if ($original->width() < EventCover::MIN_WIDTH) {
            $this->markFailed($event);

            return;
        }

        $base = EventCover::directory($event).'/'.Str::lower(Str::random(12));

        foreach (EventCover::widthsFor($original->width()) as $width) {
            $image = (clone $original)->scale(width: $width);

            Images::stripMetadataKeepingProfile($image);

            $disk->put(
                EventCover::variantPath($base, $width),
                (string) $image->encode(new WebpEncoder(
                    quality: $width >= 1080 ? Images::QUALITY_LARGE : Images::QUALITY_SMALL,
                    strip: false,
                )),
                ['visibility' => 'public', 'CacheControl' => 'public, max-age=31536000, immutable'],
            );
        }

        // Devuelve la base de las versiones que sobran: las de la portada
        // anterior o, si llegó otra subida mientras tanto, las recién hechas.
        $discarded = DB::transaction(function () use ($event, $base, $original): ?string {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->cover_upload_path !== $this->uploadPath) {
                return $base;
            }

            $previous = $event->cover_path;

            $event->forceFill([
                'cover_path' => $base,
                'cover_width' => $original->width(),
                'cover_height' => $original->height(),
                'cover_status' => CoverStatus::Ready,
                'cover_upload_path' => null,
            ])->save();

            return $previous;
        });

        $disk->delete($this->uploadPath);

        if ($discarded !== null) {
            $disk->delete(array_map(
                fn (int $width): string => EventCover::variantPath($discarded, $width),
                EventCover::WIDTHS,
            ));
        }
    }

    /**
     * Agotados los reintentos (por ejemplo, el disco no responde).
     */
    public function failed(?Throwable $exception): void
    {
        $event = $this->event->fresh();

        if ($event !== null && $event->cover_upload_path === $this->uploadPath) {
            $this->markFailed($event);
        }
    }

    private function markFailed(Event $event): void
    {
        $event->forceFill([
            'cover_status' => CoverStatus::Failed,
            'cover_upload_path' => null,
        ])->save();

        Media::disk()->delete($this->uploadPath);
    }
}
