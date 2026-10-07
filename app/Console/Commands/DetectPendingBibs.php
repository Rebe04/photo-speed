<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Jobs\DetectBibsJob;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('photos:detect-bibs {event? : Slug del evento; sin él, todos los eventos}')]
#[Description('Vuelve a encolar la lectura de dorsales de las fotos que quedaron en processed')]
class DetectPendingBibs extends Command
{
    /**
     * Para cuando Rekognition no respondió y DetectBibsJob agotó sus
     * reintentos: esas fotos quedan en `processed` (docs/ESPECIFICACION.md §5).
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

        $count = 0;

        Photo::query()
            ->where('status', PhotoStatus::Processed)
            ->when($event !== null, fn ($query) => $query->where('event_id', $event?->id))
            ->select('id')
            ->lazyById()
            ->each(function (Photo $photo) use (&$count): void {
                DetectBibsJob::dispatch($photo);
                $count++;
            });

        $this->components->info("Se encolaron {$count} fotos para leer sus dorsales.");

        return self::SUCCESS;
    }
}
