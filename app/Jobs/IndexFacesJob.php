<?php

namespace App\Jobs;

use App\Actions\Faces\AssignFacesToPeople;
use App\Enums\PhotoStatus;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\BoundingBox;
use App\Support\EventPhoto;
use App\Support\FaceCollection;
use App\Support\FaceRules;
use App\Support\Media;
use Aws\Rekognition\Exception\RekognitionException;
use Aws\Rekognition\RekognitionClient;
use Aws\ResultInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Tercer paso del pipeline (docs/ESPECIFICACION.md §5.1, tarea 1.11b):
 * registra las caras de la versión para OCR en la colección de Rekognition
 * del evento, las guarda en `face_detections` y une cada una a su persona.
 *
 * La foto ya está en `ready` y se vende desde antes: las caras la mejoran
 * después. Solo toma fotos listas sin `faces_indexed_at`; si Rekognition no
 * responde después de los reintentos, `photos:requeue-stuck` la vuelve a
 * encolar. Al terminar pide la identificación por cara del evento
 * (IdentifyBibsByFaceJob, 1.11c). Un intento que falla borra las caras que
 * registró; si ni eso alcanza (el worker muere), el intento nuevo borra las
 * que guardó. Un evento con los datos faciales borrados (1.11d) no registra
 * caras.
 */
#[DeleteWhenMissingModels]
class IndexFacesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /**
     * Esperas, en milisegundos, antes de volver a buscar una cara que
     * Rekognition acaba de registrar y todavía no encuentra: cinco búsquedas
     * en unos 15 s antes de dar el intento por fallido. Con la cola llena
     * (festival del 2026-11-29) la colección tardó más de 3 s en mostrarlas.
     *
     * @var list<int>
     */
    private const SEARCH_RETRY_MS = [1000, 2000, 4000, 8000];

    /**
     * Lo más que un intento espera, sumando todas sus caras: una foto con
     * muchas caras no pasa del `timeout` de 60 s.
     */
    private const SEARCH_WAIT_BUDGET_MS = 20_000;

    /** Milisegundos que este intento ya esperó a que aparecieran sus caras. */
    private int $searchWaitedMs = 0;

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

    public function handle(RekognitionClient $rekognition, AssignFacesToPeople $assign): void
    {
        $this->searchWaitedMs = 0;
        $photo = $this->photo->fresh();

        if ($photo === null || $photo->status !== PhotoStatus::Ready || $photo->faces_indexed_at !== null || $photo->event->facesDeleted()) {
            return;
        }

        if ($photo->width === null || $photo->height === null) {
            throw new RuntimeException("Photo {$photo->id} is ready without its size.");
        }

        // La versión para OCR: nunca el original de alta resolución.
        $image = $photo->ocr_path !== null ? Media::disk()->get($photo->ocr_path) : null;

        if ($image === null) {
            throw new RuntimeException("The OCR version of photo {$photo->id} could not be read.");
        }

        $collection = FaceCollection::id($photo->event_id);
        $this->forgetFaces($rekognition, $collection, $photo, $this->savedFaceIds($photo));

        /** @var list<array<string, mixed>> $records */
        $records = $this->indexFaces($rekognition, $collection, $photo, $image)['FaceRecords'] ?? [];
        $indexed = array_map(fn (array $record): string => (string) $record['Face']['FaceId'], $records);

        try {
            $this->saveAndAssign($rekognition, $assign, $collection, $photo, $records, EventPhoto::ocrWidth($photo->width, $photo->height));
        } catch (Throwable $exception) {
            // Desde aquí las caras ya están en la colección. El reintento solo
            // conoce las que alcanzó a guardar: no se deja ninguna sin registro (§6).
            rescue(fn () => $this->forgetFaces($rekognition, $collection, $photo, $indexed), report: false);

            throw $exception;
        }

        // Las caras nuevas pueden cambiar el dorsal de sus personas (1.11c).
        IdentifyBibsByFaceJob::request($photo->event_id);
    }

    /**
     * @param  list<array<string, mixed>>  $records  `FaceRecords` de IndexFaces
     * @param  float  $ocrWidth  ancho de la versión para OCR, para medir las caras en píxeles
     */
    private function saveAndAssign(RekognitionClient $rekognition, AssignFacesToPeople $assign, string $collection, Photo $photo, array $records, float $ocrWidth): void
    {
        $faces = [];
        $tiny = [];

        foreach ($records as $record) {
            $faceId = (string) $record['Face']['FaceId'];
            $bbox = BoundingBox::fromRekognition($record['Face']['BoundingBox'] ?? null);
            $widthPx = (int) round(($bbox['width'] ?? 0) * $ocrWidth);

            if ($bbox === null || $widthPx < FaceRules::MIN_WIDTH_PX) {
                $tiny[] = $faceId;

                continue;
            }

            $faces[] = [
                'photo_id' => $photo->id,
                'rekognition_face_id' => $faceId,
                'bbox' => $bbox,
                'sharpness' => min(10_000, max(0, (int) round((float) ($record['FaceDetail']['Quality']['Sharpness'] ?? 0) * 100))),
                'width_px' => $widthPx,
            ];
        }

        // Una cara que nadie reconoce no se queda en la colección.
        if ($tiny !== []) {
            $rekognition->deleteFaces(['CollectionId' => $collection, 'FaceIds' => $tiny]);
        }

        // Se guardan antes de buscar: si otra foto de la misma persona se
        // registra a la vez, al menos una de las dos encuentra a la otra.
        foreach ($faces as $face) {
            FaceDetection::query()->forceCreate($face);
        }

        $matches = [];

        foreach ($faces as $face) {
            $matches[$face['rekognition_face_id']] = $this->similarFaces($rekognition, $collection, $face['rekognition_face_id']);
        }

        $assign->handle($photo, $matches);
    }

    /**
     * @return list<string>
     */
    private function savedFaceIds(Photo $photo): array
    {
        return array_values($photo->faceDetections()->get()
            ->map(fn (FaceDetection $face): string => $face->rekognition_face_id)
            ->all());
    }

    /**
     * Borra las caras de un intento que se cayó, de la colección y de la
     * tabla, para registrarlas de nuevo. Primero de la colección: si eso
     * falla, las filas quedan y el siguiente intento las vuelve a borrar. Una
     * persona que se queda sin caras se borra.
     *
     * @param  list<string>  $faceIds
     */
    private function forgetFaces(RekognitionClient $rekognition, string $collection, Photo $photo, array $faceIds): void
    {
        if ($faceIds === []) {
            return;
        }

        $rekognition->deleteFaces(['CollectionId' => $collection, 'FaceIds' => $faceIds]);

        $people = $photo->faceDetections()->whereNotNull('face_person_id')->pluck('face_person_id');
        $photo->faceDetections()->delete();
        // Una persona con paquetes se conserva sin caras: la orden la nombra (1.13).
        FacePerson::query()->whereIn('id', $people)->whereDoesntHave('faceDetections')->whereDoesntHave('orderItems')->delete();
    }

    /**
     * Sin el filtro de calidad de Rekognition: descartaba caras algo
     * borrosas que sí se reconocen (§5.1). El corte es por tamaño.
     */
    private function indexFaces(RekognitionClient $rekognition, string $collection, Photo $photo, string $image): ResultInterface
    {
        $request = [
            'CollectionId' => $collection,
            'Image' => ['Bytes' => $image],
            'ExternalImageId' => (string) $photo->id,
            'QualityFilter' => 'NONE',
            'DetectionAttributes' => ['DEFAULT'],
        ];

        try {
            return $rekognition->indexFaces($request);
        } catch (RekognitionException $exception) {
            if ($exception->getAwsErrorCode() !== 'ResourceNotFoundException') {
                throw $exception;
            }
        }

        // La primera foto del evento crea su colección.
        $this->createCollection($rekognition, $collection);

        return $rekognition->indexFaces($request);
    }

    private function createCollection(RekognitionClient $rekognition, string $collection): void
    {
        try {
            $rekognition->createCollection(['CollectionId' => $collection]);
        } catch (RekognitionException $exception) {
            // Otro worker la creó primero.
            if ($exception->getAwsErrorCode() !== 'ResourceAlreadyExistsException') {
                throw $exception;
            }
        }
    }

    /**
     * @return array<string, float> FaceId => similitud
     */
    private function similarFaces(RekognitionClient $rekognition, string $collection, string $faceId): array
    {
        $result = $this->searchFaces($rekognition, $collection, $faceId);
        $similar = [];

        /** @var array<string, mixed> $match */
        foreach ($result['FaceMatches'] ?? [] as $match) {
            $similar[(string) $match['Face']['FaceId']] = (float) $match['Similarity'];
        }

        return $similar;
    }

    /**
     * Una cara recién registrada a veces todavía no se ve en la colección y
     * SearchFaces dice que no existe: se espera un momento y se busca otra
     * vez, cada vez más tiempo, sin pasar del presupuesto del intento.
     */
    private function searchFaces(RekognitionClient $rekognition, string $collection, string $faceId): ResultInterface
    {
        $delays = self::SEARCH_RETRY_MS;

        while (true) {
            try {
                return $rekognition->searchFaces([
                    'CollectionId' => $collection,
                    'FaceId' => $faceId,
                    'FaceMatchThreshold' => FaceRules::MATCH_SIMILARITY,
                    'MaxFaces' => FaceRules::SEARCH_MAX_FACES,
                ]);
            } catch (RekognitionException $exception) {
                $delay = array_shift($delays);

                if (! self::notSearchableYet($exception) || $delay === null || $this->searchWaitedMs + $delay > self::SEARCH_WAIT_BUDGET_MS) {
                    throw $exception;
                }

                Sleep::usleep($delay * 1000);
                $this->searchWaitedMs += $delay;
            }
        }
    }

    /**
     * El error de SearchFaces con una cara que la colección todavía no muestra.
     */
    private static function notSearchableYet(Throwable $exception): bool
    {
        return $exception instanceof RekognitionException
            && $exception->getAwsErrorCode() === 'InvalidParameterException'
            && str_contains(strtolower((string) $exception->getAwsErrorMessage()), 'faceid was not found');
    }
}
