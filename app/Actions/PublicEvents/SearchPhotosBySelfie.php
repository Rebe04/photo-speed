<?php

namespace App\Actions\PublicEvents;

use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\Photo;
use App\Support\SelfieMatch;
use App\Support\SelfieSearch;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Validation\ValidationException;

/**
 * Búsqueda por selfie en un evento (docs/ESPECIFICACION.md §5.1 y §6, tarea
 * 1.12b): busca la cara del selfie en la colección del evento y devuelve a
 * qué personas pertenecen las caras parecidas.
 *
 * Corre en el request, porque el selfie no se puede guardar ni encolar (§6).
 * Usa el mismo umbral que une las caras de una persona (95%).
 */
class SearchPhotosBySelfie
{
    public function __construct(private readonly SelfieSearch $selfieSearch) {}

    /**
     * @param  string  $selfie  los bytes que preparó Selfie::bytes()
     *
     * @throws ValidationException si el selfie no tiene una cara
     * @throws RekognitionException si Rekognition no responde
     */
    public function handle(Event $event, string $selfie): SelfieMatch
    {
        $similarities = $this->selfieSearch->search($event->id, $selfie);

        if ($similarities === []) {
            return new SelfieMatch([], []);
        }

        $faces = FaceDetection::query()
            ->whereIn('rekognition_face_id', array_map('strval', array_keys($similarities)))
            ->whereIn('photo_id', Photo::query()->select('id')->whereBelongsTo($event))
            ->get(['id', 'face_person_id', 'rekognition_face_id'])
            ->sortByDesc(fn (FaceDetection $face): float => $similarities[$face->rekognition_face_id]);

        return new SelfieMatch(
            array_values(array_unique($faces->pluck('face_person_id')->filter()->map(fn (mixed $id): int => (int) $id)->all())),
            array_values($faces->whereNull('face_person_id')->map(fn (FaceDetection $face): int => $face->id)->all()),
        );
    }
}
