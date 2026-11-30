<?php

namespace App\Jobs;

use App\Enums\PhotoArchiveStatus;
use App\Models\Photo;
use App\Models\PhotoArchive;
use App\Notifications\PhotoArchiveReady;
use App\Support\Media;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use RuntimeException;
use Throwable;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * Arma el ZIP con las fotos compradas en un evento (docs/ESPECIFICACION.md
 * §4.3, tarea 2.11) y avisa por correo cuando está listo.
 *
 * Los originales se bajan de Spaces uno a la vez y se escriben de corrido en
 * el ZIP, sin comprimir: los JPG no se achican. En el disco del servidor solo
 * están el ZIP y una foto. Cada foto conserva el nombre de la descarga suelta,
 * `{slug}-{id}.jpg`.
 *
 * Va en su propia cola y conexión (`zips`, con `retry_after` de 2000 s): un
 * paquete grande tarda minutos y no puede frenar las fotos que se procesan.
 */
#[DeleteWhenMissingModels]
class BuildPhotoArchiveJob implements ShouldQueue
{
    use Queueable;

    public const CONNECTION = 'redis-zips';

    public const QUEUE = 'zips';

    public int $tries = 2;

    public int $backoff = 60;

    /** Menos que `retry_after` de su conexión (2000 s). */
    public int $timeout = 1800;

    public bool $failOnTimeout = true;

    public function __construct(public PhotoArchive $archive)
    {
        $this->onConnection(self::CONNECTION)->onQueue(self::QUEUE);
    }

    public function handle(): void
    {
        $archive = $this->archive->fresh(['event', 'user']);

        if ($archive === null || $archive->status !== PhotoArchiveStatus::Pending) {
            return;
        }

        $zipFile = $this->tempFile();
        $photoFile = $this->tempFile();

        try {
            $this->write($archive, $zipFile, $photoFile);

            $path = "archives/{$archive->id}.zip";
            $stream = fopen($zipFile, 'rb') ?: throw new RuntimeException("The ZIP of archive {$archive->id} could not be read.");

            try {
                if (! Media::disk()->writeStream($path, $stream, ['visibility' => 'private'])) {
                    throw new RuntimeException("The ZIP of archive {$archive->id} could not be uploaded.");
                }
            } finally {
                fclose($stream);
            }

            $archive->forceFill([
                'status' => PhotoArchiveStatus::Ready,
                'path' => $path,
                'size_bytes' => (int) filesize($zipFile),
                'expires_at' => now()->addHours((int) config('photospeed.archive_hours')),
            ])->save();
        } finally {
            @unlink($zipFile);
            @unlink($photoFile);
        }

        $archive->user->notify(new PhotoArchiveReady($archive));
    }

    public function failed(?Throwable $exception): void
    {
        PhotoArchive::query()
            ->whereKey($this->archive->id)
            ->where('status', PhotoArchiveStatus::Pending)
            ->update(['status' => PhotoArchiveStatus::Failed]);
    }

    private function write(PhotoArchive $archive, string $zipFile, string $photoFile): void
    {
        $output = fopen($zipFile, 'wb') ?: throw new RuntimeException("The ZIP of archive {$archive->id} could not be created.");

        try {
            $zip = new ZipStream(
                outputStream: $output,
                defaultCompressionMethod: CompressionMethod::STORE,
                // Con el tamaño y el CRC adelante: el Archive Utility de macOS
                // no abre bien los ZIP sin comprimir que los dejan para el final.
                defaultEnableZeroHeader: false,
                sendHttpHeaders: false,
            );

            $photos = Photo::query()
                ->whereIn('id', $archive->photo_ids)
                ->orderBy('taken_at')
                ->orderBy('id')
                ->get(['id', 'original_path', 'taken_at']);

            foreach ($photos as $photo) {
                $this->download($photo->original_path, $photoFile);

                $zip->addFileFromPath(
                    fileName: "{$archive->event->slug}-{$photo->id}.jpg",
                    path: $photoFile,
                    lastModificationDateTime: $photo->taken_at instanceof DateTimeInterface ? $photo->taken_at : null,
                );
            }

            $zip->finish();
        } finally {
            fclose($output);
        }
    }

    /**
     * Baja un original de Spaces a un archivo del servidor, sin cargarlo en memoria.
     */
    private function download(string $path, string $target): void
    {
        $input = Media::disk()->readStream($path) ?? throw new RuntimeException("The original {$path} could not be read.");
        $output = fopen($target, 'wb') ?: throw new RuntimeException("The file {$target} could not be written.");

        try {
            if (stream_copy_to_stream($input, $output) === false) {
                throw new RuntimeException("The original {$path} could not be copied.");
            }
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    private function tempFile(): string
    {
        return tempnam(sys_get_temp_dir(), 'photo-archive-') ?: throw new RuntimeException('No temporary file for the ZIP.');
    }
}
