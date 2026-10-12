<?php

namespace App\Support;

use Aws\Rekognition\Exception\RekognitionException;
use Aws\Rekognition\RekognitionClient;
use Aws\ResultInterface;
use Illuminate\Validation\ValidationException;

/**
 * Busca un selfie en la colección de Rekognition de un evento
 * (docs/ESPECIFICACION.md §6): la búsqueda por selfie (1.12b) en un evento y
 * «borrar mis datos» (1.11d) en todos. Rekognition busca con la cara más
 * grande del selfie.
 */
class SelfieSearch
{
    /** El máximo de Rekognition: también las caras borrosas sin persona. */
    private const int MAX_FACES = 4096;

    public function __construct(private readonly RekognitionClient $rekognition) {}

    /**
     * @return array<string, float> FaceId => similitud, de la más parecida a la menos
     *
     * @throws ValidationException si el selfie no tiene una cara
     * @throws RekognitionException si Rekognition no responde
     */
    public function search(int $eventId, string $selfie): array
    {
        try {
            return $this->matches($this->rekognition->searchFacesByImage($this->request($eventId, $selfie)));
        } catch (RekognitionException $exception) {
            return $this->failed($exception);
        }
    }

    /**
     * Busca en las colecciones de estos eventos a la vez: las peticiones
     * salen juntas y aquí se espera cada respuesta.
     *
     * @param  array<int, int>  $eventIds
     * @return array<int, array<string, float>> evento => FaceId => similitud
     *
     * @throws ValidationException si el selfie no tiene una cara
     * @throws RekognitionException si Rekognition no responde
     */
    public function searchAll(array $eventIds, string $selfie): array
    {
        $promises = [];

        foreach ($eventIds as $eventId) {
            $promises[$eventId] = $this->rekognition->searchFacesByImageAsync($this->request($eventId, $selfie));
        }

        $found = [];

        foreach ($promises as $eventId => $promise) {
            try {
                $found[$eventId] = $this->matches($promise->wait());
            } catch (RekognitionException $exception) {
                $found[$eventId] = $this->failed($exception);
            }
        }

        return $found;
    }

    /**
     * Con el umbral de unir caras (§5.1): mezclar es peor que no encontrar,
     * le mostraría a alguien las fotos de otro.
     *
     * @return array<string, mixed>
     */
    private function request(int $eventId, string $selfie): array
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
     * @return array<string, float>
     */
    private function matches(ResultInterface $result): array
    {
        $matches = [];

        /** @var array<string, mixed> $match */
        foreach ($result['FaceMatches'] ?? [] as $match) {
            $matches[(string) $match['Face']['FaceId']] = (float) $match['Similarity'];
        }

        arsort($matches);

        return $matches;
    }

    /**
     * @return array<string, float>
     */
    private function failed(RekognitionException $reason): array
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
}
