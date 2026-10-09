<?php

namespace App\Actions\Faces;

use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\FaceCollection;
use App\Support\FaceRules;
use Aws\Rekognition\Exception\RekognitionException;
use Aws\Rekognition\RekognitionClient;
use Aws\ResultInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Borrar mis datos» (docs/ESPECIFICACION.md §6, tarea 1.11d): con un selfie
 * busca al titular en las colecciones de todos los eventos que todavía tienen
 * caras y borra las de su persona, de la colección y de `face_detections`.
 *
 * Se conservan sus dorsales y el de su persona: sus fotos se siguen
 * encontrando por dorsal. La identificación por cara (1.11c) ya no toca lo
 * que decidió con sus caras (`face_erased_at`, `faces_erased_at`): sin ellas,
 * la vuelta siguiente borraría los dorsales que puso la cara y devolvería al
 * estado del OCR las lecturas que corrigió (el «867» de su «1867» se le
 * vendería al corredor del 867).
 *
 * Corre en el request, porque el selfie no se puede guardar ni encolar (§6):
 * busca en varias colecciones a la vez. Repetirla no hace daño: si ya no
 * encuentra la cara, no borra nada.
 */
class EraseFaceData
{
    /**
     * Búsquedas a la vez: por debajo del límite de peticiones por segundo de
     * Rekognition (5 en algunas regiones, 1.20).
     */
    public const int CONCURRENCY = 5;

    /** El máximo de Rekognition: también las caras borrosas sin persona. */
    private const int MAX_FACES = 4096;

    /** El máximo de FaceIds de una llamada a DeleteFaces. */
    private const int DELETE_CHUNK = 4096;

    public function __construct(private RekognitionClient $rekognition) {}

    /**
     * @param  string  $selfie  los bytes que preparó Selfie::bytes()
     * @return int en cuántos eventos borró caras; no se le muestra a quien
     *             subió el selfie, porque diría a qué carreras fue esa persona
     *
     * @throws ValidationException si el selfie no tiene una cara
     * @throws RekognitionException si Rekognition no responde; lo ya borrado queda borrado
     */
    public function handle(string $selfie): int
    {
        $erased = 0;

        Event::query()
            ->whereNull('faces_deleted_at')
            ->whereHas('photos.faceDetections')
            ->select('id')
            ->chunkById(self::CONCURRENCY, function (Collection $events) use ($selfie, &$erased): void {
                foreach ($this->searchAll(array_map('intval', $events->modelKeys()), $selfie) as $eventId => $faceIds) {
                    if ($faceIds !== [] && $this->erase($eventId, $selfie)) {
                        $erased++;
                    }
                }
            });

        return $erased;
    }

    /**
     * Busca en las colecciones de estos eventos a la vez: las peticiones
     * salen juntas y aquí se espera cada respuesta.
     *
     * @param  array<int, int>  $eventIds
     * @return array<int, list<string>> evento => FaceIds parecidos
     */
    private function searchAll(array $eventIds, string $selfie): array
    {
        $promises = [];

        foreach ($eventIds as $eventId) {
            $promises[$eventId] = $this->rekognition->searchFacesByImageAsync($this->searchRequest($eventId, $selfie));
        }

        $found = [];

        foreach ($promises as $eventId => $promise) {
            try {
                $found[$eventId] = $this->faceIds($promise->wait());
            } catch (RekognitionException $exception) {
                $found[$eventId] = $this->failedSearch($exception);
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function search(int $eventId, string $selfie): array
    {
        try {
            return $this->faceIds($this->rekognition->searchFacesByImage($this->searchRequest($eventId, $selfie)));
        } catch (RekognitionException $exception) {
            return $this->failedSearch($exception);
        }
    }

    /**
     * Rekognition busca con la cara más grande del selfie.
     *
     * @return array<string, mixed>
     */
    private function searchRequest(int $eventId, string $selfie): array
    {
        return [
            'CollectionId' => FaceCollection::id($eventId),
            'Image' => ['Bytes' => $selfie],
            'FaceMatchThreshold' => FaceRules::MATCH_SIMILARITY,
            'MaxFaces' => self::MAX_FACES,
            'QualityFilter' => 'NONE',
        ];
    }

    /**
     * @return list<string>
     */
    private function faceIds(ResultInterface $result): array
    {
        $faceIds = [];

        /** @var array<string, mixed> $match */
        foreach ($result['FaceMatches'] ?? [] as $match) {
            $faceIds[] = (string) $match['Face']['FaceId'];
        }

        return $faceIds;
    }

    /**
     * @return list<string>
     */
    private function failedSearch(RekognitionException $reason): array
    {
        return match ($reason->getAwsErrorCode()) {
            // El evento todavía no registra caras, o se están borrando (1.11d).
            'ResourceNotFoundException' => [],
            'InvalidParameterException' => throw ValidationException::withMessages([
                'selfie' => __('We could not find a face in the photo. Upload one where your face can be seen.'),
            ]),
            default => throw $reason,
        };
    }

    /**
     * Borra las caras del titular en el evento y todas las de sus personas.
     * Con el evento bloqueado, como AssignFacesToPeople, y buscando de nuevo
     * ya con el candado: una foto suya que se estaba registrando entra en la
     * búsqueda, porque registra la cara antes de esperar el candado.
     *
     * Rekognition va al final y dentro de la transacción: si falla, no se
     * borra ninguna fila y el titular lo intenta de nuevo; si se borraran
     * las filas primero, los vectores quedarían en la colección sin nada que
     * los nombre.
     *
     * @return bool si borró algo
     */
    private function erase(int $eventId, string $selfie): bool
    {
        return DB::transaction(function () use ($eventId, $selfie): bool {
            $event = Event::query()->whereKey($eventId)->lockForUpdate()->first();

            // Ya se están borrando los datos faciales de todo el evento.
            if ($event === null || $event->facesDeleted()) {
                return false;
            }

            $matched = $this->search($eventId, $selfie);

            if ($matched === []) {
                return false;
            }

            $eventFaces = fn (): Builder => FaceDetection::query()
                ->whereIn('photo_id', Photo::query()->select('id')->where('event_id', $eventId));
            $people = $eventFaces()->select('face_person_id')->whereIn('rekognition_face_id', $matched)->whereNotNull('face_person_id');
            $faces = $eventFaces()->where(fn (Builder $query) => $query
                ->whereIn('rekognition_face_id', $matched)
                ->orWhereIn('face_person_id', $people));

            // También las que encontró sin fila: un intento de IndexFacesJob que se cayó.
            $faceIds = array_values(array_unique([...$matched, ...$faces->clone()->pluck('rekognition_face_id')->all()]));

            $this->keepBibs($faces);
            FacePerson::query()->whereIn('id', $people->clone())->update(['faces_erased_at' => now()]);
            // Los dorsales unidos a estas caras se quedan sin cara (nullOnDelete).
            FaceDetection::query()->whereIn('id', $faces->clone()->select('id'))->delete();

            foreach (array_chunk($faceIds, self::DELETE_CHUNK) as $chunk) {
                $this->deleteFaces(FaceCollection::id($eventId), $chunk);
            }

            return true;
        });
    }

    /**
     * Marca lo que la identificación decidió con estas caras, para que no lo
     * deshaga: los dorsales unidos a ellas, de todo origen (los que puso la
     * cara y las lecturas que corrigió o descartó), y en sus fotos los
     * números de la persona que el plan confirmó lejos de la cara (§5.1,
     * «Propagación»). Lo que revisó alguien ya no lo toca.
     *
     * @param  Builder<FaceDetection>  $faces
     */
    private function keepBibs(Builder $faces): void
    {
        $linked = BibDetection::query()->whereIn('face_detection_id', $faces->clone()->select('id'));

        BibDetection::query()
            ->whereNull('reviewed_by')
            ->whereNull('face_erased_at')
            ->where(fn (Builder $query) => $query
                ->whereIn('face_detection_id', $faces->clone()->select('id'))
                ->orWhere(fn (Builder $inPhotos) => $inPhotos
                    ->whereIn('photo_id', $faces->clone()->select('photo_id'))
                    ->whereIn('bib_number', $linked->clone()->select('bib_number'))))
            ->update(['face_erased_at' => now()]);
    }

    /**
     * @param  list<string>  $faceIds
     */
    private function deleteFaces(string $collection, array $faceIds): void
    {
        try {
            $this->rekognition->deleteFaces(['CollectionId' => $collection, 'FaceIds' => $faceIds]);
        } catch (RekognitionException $exception) {
            // La colección se borró mientras tanto, con las caras.
            if ($exception->getAwsErrorCode() !== 'ResourceNotFoundException') {
                throw $exception;
            }
        }
    }
}
