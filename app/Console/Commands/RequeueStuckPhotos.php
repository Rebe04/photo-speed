<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Jobs\IndexFacesJob;
use App\Jobs\ProcessPhotoJob;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('photos:requeue-stuck {event? : Slug del evento; sin él, todos los eventos}')]
#[Description('Vuelve a encolar las fotos que llevan un rato en uploaded, en processed o listas sin sus caras, y la identificación por cara pendiente')]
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
     * (docs/ESPECIFICACION.md §5). También la identificación por cara de un
     * evento que se pidió y no terminó (1.11c), salvo si sus datos faciales
     * ya se borraron (1.11d).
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
                ->orWhere(fn (Builder $ready) => $ready->where('status', PhotoStatus::Ready)->whereNull('faces_indexed_at')
                    // Sin datos faciales (1.11d) ya no se registran caras.
                    ->whereHas('event', fn ($event) => $event->whereNull('faces_deleted_at'))))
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

        // La identificación por cara de un evento (1.11c) que se pidió y no corrió.
        $events = 0;

        Event::query()
            ->whereNotNull('bibs_identification_requested_at')
            ->whereNull('faces_deleted_at')
            ->where('bibs_identification_requested_at', '<=', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->where(fn ($query) => $query
                ->whereNull('bibs_identified_at')
                ->orWhereColumn('bibs_identified_at', '<', 'bibs_identification_requested_at'))
            ->when($event !== null, fn ($query) => $query->whereKey($event?->id))
            ->lazyById()
            ->each(function (Event $stuck) use (&$events): void {
                IdentifyBibsByFaceJob::dispatch($stuck);
                $events++;
            });

        $this->components->info(sprintf(
            'Se encolaron %d fotos para procesar, %d para leer sus dorsales y %d para registrar sus caras, y %d eventos para identificar dorsales por cara.',
            $counts[PhotoStatus::Uploaded->value],
            $counts[PhotoStatus::Processed->value],
            $counts[PhotoStatus::Ready->value],
            $events,
        ));

        return self::SUCCESS;
    }
}
