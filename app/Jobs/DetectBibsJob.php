<?php

namespace App\Jobs;

use App\Enums\BibDetectionSource;
use App\Enums\EventStatus;
use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\Photo;
use App\Support\BibReader;
use App\Support\Media;
use Aws\Rekognition\RekognitionClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Segundo paso del pipeline (docs/ESPECIFICACION.md §5): lee los dorsales
 * de la versión para OCR con Rekognition DetectText, los guarda en
 * `bib_detections` y deja la foto en `ready`. La primera foto lista del
 * evento lo pasa a `selling`. Después encola IndexFacesJob.
 *
 * Es idempotente: solo toma fotos en `processed` y reemplaza las lecturas
 * del OCR sin tocar los dorsales puestos a mano. Si Rekognition
 * no responde después de los reintentos, la foto se queda en `processed` (es
 * válida) y `photos:requeue-stuck` la vuelve a encolar.
 *
 * Un evento sin dorsales (1.23) no llama a Rekognition: la foto queda en
 * `ready` sin dorsales y sigue a IndexFacesJob, por el mismo camino.
 *
 * @phpstan-import-type BibReading from BibReader
 */
#[DeleteWhenMissingModels]
class DetectBibsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Menos que `retry_after` de Redis (90 s), para que otro worker no la tome a medias. */
    public int $timeout = 60;

    /** Un job por foto: `photos:requeue-stuck` no le suma otro mientras espera turno. */
    public int $uniqueFor = 3600;

    public function __construct(public Photo $photo)
    {
        $this->onQueue('images');
    }

    public function uniqueId(): string
    {
        return (string) $this->photo->id;
    }

    public function handle(RekognitionClient $rekognition): void
    {
        $photo = $this->photo->fresh(['event.rules']);

        if ($photo === null || $photo->status !== PhotoStatus::Processed) {
            return;
        }

        // Un evento sin dorsales (1.23) no llama al OCR: la foto pasa a
        // `ready` sin dorsales, igual que una donde no se leyó ninguno, y
        // sigue a sus caras.
        $bibs = $photo->event->uses_bibs ? $this->readBibs($rekognition, $photo) : [];

        $ready = DB::transaction(function () use ($photo, $bibs): bool {
            // Con la foto bloqueada: si dos copias del job terminan a la vez, la segunda ya la ve lista.
            $locked = Photo::query()->whereKey($photo->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== PhotoStatus::Processed) {
                return false;
            }

            $locked->bibDetections()->where('source', BibDetectionSource::Ocr)->delete();
            // Un dorsal puesto a mano manda sobre la lectura.
            $existing = $locked->bibDetections()->pluck('bib_number')->all();

            foreach ($bibs as $bib) {
                if (in_array($bib['bib_number'], $existing, true)) {
                    continue;
                }

                $locked->bibDetections()->forceCreate([...$bib, 'source' => BibDetectionSource::Ocr]);
            }

            $locked->status = PhotoStatus::Ready;
            $locked->save();

            // Las fotos se venden apenas existen (§4.3).
            Event::query()
                ->whereKey($locked->event_id)
                ->where('status', EventStatus::Published)
                ->update(['status' => EventStatus::Selling]);

            return true;
        });

        // La foto ya se vende; las caras la mejoran después (§5.1).
        if ($ready) {
            IndexFacesJob::dispatch($photo);
        }
    }

    /**
     * Los dorsales que lee Rekognition DetectText en la versión para OCR,
     * dentro del rango del evento.
     *
     * @return list<BibReading>
     */
    private function readBibs(RekognitionClient $rekognition, Photo $photo): array
    {
        // La versión para OCR: sin marca de agua y nunca el original de alta
        // resolución. Pesa alrededor de 1 MB, bajo el límite de 5 MB en bytes.
        $image = $photo->ocr_path !== null ? Media::disk()->get($photo->ocr_path) : null;

        if ($image === null) {
            throw new RuntimeException("The OCR version of photo {$photo->id} could not be read.");
        }

        $result = $rekognition->detectText([
            'Image' => ['Bytes' => $image],
            'Filters' => ['WordFilter' => ['MinConfidence' => BibReader::SUGGESTED_BPS / 100]],
        ]);

        /** @var list<array<string, mixed>> $detections */
        $detections = $result['TextDetections'] ?? [];

        return BibReader::read($detections, $photo->event->rules?->bib_min, $photo->event->rules?->bib_max);
    }
}
