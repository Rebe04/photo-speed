<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\HomeImage;
use App\Models\Photo;
use App\Support\EventCover;
use App\Support\HomeImages;
use App\Support\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\FileAttributes;
use League\Flysystem\StorageAttributes;

#[Signature('uploads:prune')]
#[Description('Borra los originales de fotos y las portadas que se subieron y nunca se confirmaron')]
class PruneUnconfirmedUploads extends Command
{
    /** Horas que se espera la confirmación de un archivo antes de borrarlo (§5). */
    public const int AFTER_HOURS = 24;

    /**
     * Días después del cierre de la subida que se siguen revisando las fotos
     * de un evento. Después ya no puede llegar ninguna (las URLs prefirmadas
     * se piden con la subida abierta y vencen en minutos); el margen cubre
     * los días en que el scheduler no corrió.
     */
    public const int CLOSED_UPLOADS_DAYS = 7;

    /** Originales que se buscan en la base de una vez. */
    private const int CHUNK = 500;

    /**
     * El navegador sube directo a Spaces y después confirma (1.7). Si no
     * confirma (cerró la pestaña, se quedó sin red, no le cupo en el cupo),
     * el archivo queda sin foto. Una regla de ciclo de vida de Spaces no
     * sirve: filtra por prefijo, y los confirmados comparten el suyo
     * (docs/ESPECIFICACION.md §5). Las portadas subidas se borran al
     * procesarse, así que cualquiera que quede en `uploads/` sobra, salvo la
     * que espera su job (`cover_upload_path`).
     *
     * Un evento con la subida cerrada hace más de CLOSED_UPLOADS_DAYS ya no
     * se revisa: si el scheduler estuvo parado más tiempo, sus sobrantes se
     * borran a mano.
     * Se programa en routes/console.php.
     */
    public function handle(): int
    {
        $disk = Media::disk();
        assert($disk instanceof FilesystemAdapter);
        $before = now()->subHours(self::AFTER_HOURS)->getTimestamp();

        $originals = 0;

        Event::query()
            ->whereHas('rules', fn (Builder $rules) => $rules->where('upload_deadline', '>=', now()->subDays(self::CLOSED_UPLOADS_DAYS)))
            ->where('event_date', '<=', now()->toDateString())
            ->select('id')
            ->lazyById()
            ->each(function (Event $event) use ($disk, $before, &$originals): void {
                foreach ($disk->directories("events/{$event->id}/photos") as $photographer) {
                    $originals += $this->pruneOriginals($disk, "{$photographer}/originals", $before);
                }
            });

        $covers = 0;

        Event::query()->select(['id', 'cover_upload_path'])->lazyById()->each(function (Event $event) use ($disk, $before, &$covers): void {
            // La que espera su job (Horizon caído, un reintento) no se toca.
            $stale = array_values(array_diff(
                $this->staleFiles($disk, EventCover::directory($event).'/uploads', $before),
                array_filter([$event->cover_upload_path]),
            ));
            $disk->delete($stale);
            $covers += count($stale);
        });

        // Fotos del inicio (1.24): el original se queda mientras alguna foto lo use.
        $homeImages = 0;

        foreach (array_chunk($this->staleFiles($disk, HomeImages::DIRECTORY.'/originals', $before), self::CHUNK) as $paths) {
            $used = HomeImage::query()->whereIn('original_path', $paths)->pluck('original_path')->all();
            $orphans = array_values(array_diff($paths, $used));

            $disk->delete($orphans);
            $homeImages += count($orphans);
        }

        $this->components->info(sprintf(
            'Se borraron %d originales, %d portadas y %d fotos del inicio sin confirmar.',
            $originals,
            $covers,
            $homeImages,
        ));

        return self::SUCCESS;
    }

    /**
     * Borra los originales del directorio que llevan más del plazo sin foto.
     */
    private function pruneOriginals(FilesystemAdapter $disk, string $directory, int $before): int
    {
        $deleted = 0;

        foreach (array_chunk($this->staleFiles($disk, $directory, $before), self::CHUNK) as $paths) {
            $confirmed = Photo::query()->whereIn('original_path', $paths)->pluck('original_path')->all();
            $orphans = array_values(array_diff($paths, $confirmed));

            $disk->delete($orphans);
            $deleted += count($orphans);
        }

        return $deleted;
    }

    /**
     * Los archivos del directorio (sin subdirectorios) modificados antes de
     * esa hora. La fecha sale del listado, sin pedirla archivo por archivo.
     *
     * @return list<string>
     */
    private function staleFiles(FilesystemAdapter $disk, string $directory, int $before): array
    {
        return array_values($disk->getDriver()->listContents($directory, false)
            ->filter(fn (StorageAttributes $item): bool => $item instanceof FileAttributes
                && ($item->lastModified() ?? $disk->lastModified($item->path())) < $before)
            ->map(fn (StorageAttributes $item): string => $item->path())
            ->toArray());
    }
}
