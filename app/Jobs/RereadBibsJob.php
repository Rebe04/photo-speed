<?php

namespace App\Jobs;

use App\Enums\BibDetectionSource;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Photo;
use App\Support\BibOcr;
use App\Support\BibReader;
use Aws\Rekognition\RekognitionClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\DB;

/**
 * Vuelve a leer con Rekognition DetectText una foto ya lista para saber qué
 * texto dio cada lectura del OCR de antes de la 1.34, que se guardaba sin
 * sus ceros (docs/ESPECIFICACION.md §5). Lo encola `bibs:reread`.
 *
 * Solo completa `detected_text` de las lecturas que ya existen: no crea ni
 * borra filas, no cambia su estado ni la cara a la que están unidas. Con el
 * texto, la identificación por cara descarta las lecturas sin revisar con
 * menos cifras que los dorsales del evento (el «6» que no es el 006).
 */
#[DeleteWhenMissingModels]
class RereadBibsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** Menos que `retry_after` de Redis (90 s), como DetectBibsJob. */
    public int $timeout = 60;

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

        if ($photo === null || $photo->status !== PhotoStatus::Ready || ! $photo->event->uses_bibs) {
            return;
        }

        $detections = BibOcr::detect($rekognition, $photo);
        // El texto con las cifras del evento manda: si en la foto están el
        // «006» y un «6» suelto, la lectura del 6 es la del dorsal. Solo si
        // no hay ninguna completa, queda la corta. (Las claves son números:
        // se unen con +, que no las renumera.)
        $full = array_column(BibReader::read($detections, null, null, $photo->event->rules?->bib_digits), 'detected_text', 'bib_number');
        $any = array_column(BibReader::read($detections, null, null), 'detected_text', 'bib_number');
        $texts = $full + $any;

        $updated = DB::transaction(function () use ($photo, $texts): int {
            // Bloqueada, como cada cambio de la revisión (1.11).
            Photo::query()->whereKey($photo->id)->lockForUpdate()->first();
            $count = 0;

            $photo->bibDetections()
                ->where('source', BibDetectionSource::Ocr)
                ->whereNull('detected_text')
                ->get()
                ->each(function (BibDetection $detection) use ($texts, &$count): void {
                    $text = $texts[$detection->bib_number] ?? null;

                    if ($text !== null) {
                        $detection->forceFill(['detected_text' => $text])->save();
                        $count++;
                    }
                });

            return $count;
        });

        if ($updated > 0) {
            IdentifyBibsByFaceJob::request($photo->event_id);
        }
    }
}
