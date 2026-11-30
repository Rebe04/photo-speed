<?php

namespace App\Console\Commands;

use App\Enums\BibDetectionSource;
use App\Enums\PhotoStatus;
use App\Jobs\RereadBibsJob;
use App\Models\Event;
use App\Models\Photo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('bibs:reread {event : Slug del evento} {--dry-run : Solo cuenta las fotos, sin encolarlas}')]
#[Description('Vuelve a leer los dorsales cortos de un evento con ceros a la izquierda, para descartar el «6» que no es el 006')]
class RereadBibs extends Command
{
    /**
     * Las lecturas del OCR de antes de la 1.34 se guardaron sin sus ceros:
     * el «006» y el «6» de una pantaloneta quedaron iguales. En un evento con
     * cifras fijas (docs/ESPECIFICACION.md §3.1 y §5) se vuelven a leer solo
     * las fotos que tienen alguna lectura sin revisar más corta que sus
     * dorsales y sin el texto leído. Cada foto cuesta una llamada a
     * DetectText. Las fotos revisadas sin dorsal visible no se leen.
     */
    public function handle(): int
    {
        $slug = (string) $this->argument('event');
        $event = Event::query()->with('rules')->where('slug', $slug)->first();

        if ($event === null) {
            $this->components->error("No existe ningún evento con el slug {$slug}.");

            return self::FAILURE;
        }

        $digits = $event->rules?->bib_digits;

        if (! $event->uses_bibs || $digits === null) {
            $this->components->error('El evento no escribe sus dorsales con ceros a la izquierda. Pon el primer dorsal con sus ceros en las reglas (por ejemplo, 001).');

            return self::FAILURE;
        }

        $photos = Photo::query()
            ->where('event_id', $event->id)
            ->where('status', PhotoStatus::Ready)
            ->whereNull('bibs_reviewed_at')
            ->whereHas('bibDetections', fn (Builder $detections) => $detections
                ->where('source', BibDetectionSource::Ocr)
                ->whereNull('reviewed_by')
                ->whereNull('detected_text')
                ->whereRaw('char_length(bib_number) < ?', [$digits]));

        if ($this->option('dry-run')) {
            $this->components->info(sprintf('Hay %d fotos para volver a leer en «%s».', $photos->count(), $event->name));

            return self::SUCCESS;
        }

        $count = 0;

        $photos->select(['id'])->lazyById()->each(function (Photo $photo) use (&$count): void {
            RereadBibsJob::dispatch($photo);
            $count++;
        });

        $this->components->info(sprintf('Se encolaron %d fotos de «%s» para volver a leer sus dorsales.', $count, $event->name));

        return self::SUCCESS;
    }
}
