<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Jobs\IndexFacesJob;
use App\Jobs\ProcessPhotoJob;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('photos:requeue-stuck {event? : Slug del evento; sin él, todos los eventos}')]
#[Description('Vuelve a encolar las fotos que llevan un rato en uploaded, en processed o listas sin sus caras')]
class RequeueStuckPhotos extends Command
{
    /**
     * Minutos sin avanzar para dar una foto por atascada. Una foto que solo
     * espera turno en una cola atrasada no recibe otro job: los jobs del
     * pipeline son únicos por foto.
     */
    public const int STUCK_AFTER_MINUTES = 15;

    /**
     * Un job perdido (un despliegue, un reinicio de Redis) o agotado (Spaces
     * o Rekognition no respondieron) deja la foto en `uploaded` o en
     * `processed`, invisible para siempre, o lista sin sus caras
     * (docs/ESPECIFICACION.md §5).
     * Se programa en routes/console.php.
     */
    public function handle(): int
    {
        $slug = $this->argument('event');
        $event = null;

        if (is_string($slug)) {
            $event = Event::query()->where('slug', $slug)->first();

            if ($event === null) {
                $this->components->error("No existe ningún evento con el slug {$slug}.");

                return self::FAILURE;
            }
        }

        $counts = [PhotoStatus::Uploaded->value => 0, PhotoStatus::Processed->value => 0, PhotoStatus::Ready->value => 0];

        Photo::query()
            ->where(fn ($query) => $query
                ->whereIn('status', [PhotoStatus::Uploaded, PhotoStatus::Processed])
                ->orWhere(fn ($ready) => $ready->where('status', PhotoStatus::Ready)->whereNull('faces_indexed_at')))
            ->where('updated_at', '<=', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->when($event !== null, fn ($query) => $query->where('event_id', $event?->id))
            ->select(['id', 'status'])
            ->lazyById()
            ->each(function (Photo $photo) use (&$counts): void {
                match ($photo->status) {
                    PhotoStatus::Uploaded => ProcessPhotoJob::dispatch($photo),
                    PhotoStatus::Processed => DetectBibsJob::dispatch($photo),
                    default => IndexFacesJob::dispatch($photo),
                };

                $counts[$photo->status->value]++;
            });

        $this->components->info(sprintf(
            'Se encolaron %d fotos para procesar, %d para leer sus dorsales y %d para registrar sus caras.',
            $counts[PhotoStatus::Uploaded->value],
            $counts[PhotoStatus::Processed->value],
            $counts[PhotoStatus::Ready->value],
        ));

        return self::SUCCESS;
    }
}
