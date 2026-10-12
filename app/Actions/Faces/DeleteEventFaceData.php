<?php

namespace App\Actions\Faces;

use App\Actions\Sales\CopyFacePackagePhotos;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\Photo;
use App\Support\FaceCollection;
use Aws\Rekognition\Exception\RekognitionException;
use Aws\Rekognition\RekognitionClient;

/**
 * Borra los datos faciales de un evento al terminar su plazo de retención
 * (docs/ESPECIFICACION.md §6, tarea 1.11d): sus `face_detections` y la
 * colección de Rekognition, con los vectores. Se conservan las personas
 * (`face_people`) y todos los dorsales, también los de origen `face`, porque
 * las compras dependen de ellos.
 *
 * El orden importa:
 * 1. La marca `events.faces_deleted_at`: desde ahí el evento no registra
 *    caras ni identifica dorsales por cara, que sin caras borraría los
 *    dorsales de origen `face`.
 * 2. Las fotos de cada paquete por cara, copiadas a su derecho
 *    (`entitlement_photos`), y después las filas.
 * 3. La colección, al final, y la marca `face_collection_deleted_at`. Un
 *    `IndexFacesJob` que ya había pasado su revisión puede registrar caras
 *    mientras tanto: si las guardó antes del paso 3, sus vectores se van con
 *    la colección; si después, quedan sus filas y `faces:delete-expired`
 *    vuelve al evento al día siguiente. También vuelve mientras falte la
 *    segunda marca. Repetirla no hace daño.
 */
class DeleteEventFaceData
{
    public function __construct(
        private RekognitionClient $rekognition,
        private CopyFacePackagePhotos $copyFacePackagePhotos,
    ) {}

    public function handle(Event $event): void
    {
        Event::query()->whereKey($event->id)->whereNull('faces_deleted_at')->toBase()->update(['faces_deleted_at' => now()]);

        $this->copyFacePackagePhotos->forEvent($event->id);

        // Los dorsales unidos a estas caras se quedan sin cara (nullOnDelete).
        FaceDetection::query()
            ->whereIn('photo_id', Photo::query()->select('id')->where('event_id', $event->id))
            ->delete();

        $this->deleteCollection(FaceCollection::id($event->id));

        Event::query()->whereKey($event->id)->toBase()->update(['face_collection_deleted_at' => now()]);
    }

    private function deleteCollection(string $collection): void
    {
        try {
            $this->rekognition->deleteCollection(['CollectionId' => $collection]);
        } catch (RekognitionException $exception) {
            // Ya se borró, o el evento nunca registró caras.
            if ($exception->getAwsErrorCode() !== 'ResourceNotFoundException') {
                throw $exception;
            }
        }
    }
}
