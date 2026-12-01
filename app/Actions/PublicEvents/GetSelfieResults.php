<?php

namespace App\Actions\PublicEvents;

use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FaceDetection;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\PublicPhoto;
use App\Support\SelfieMatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Resultados de la búsqueda por selfie (1.12b, resources/js/pages/public/events/selfie.tsx).
 *
 * Muestra las fotos de las personas que encontró el selfie y de sus caras
 * borrosas sin persona, también las que no tienen su dorsal legible (§5.1).
 * Su persona es la de la coincidencia más parecida, y de ella sale el
 * paquete (§3.3, 1.36): las fotos de su cara y las de su dorsal, si la cara
 * le dio uno, leído sin ninguna cara. Las fotos que el paquete no cubre se
 * venden sueltas. En el orden en que se tomaron y sin paginar, como por dorsal.
 */
class GetSelfieResults
{
    public function __construct(private readonly GetPublicEvent $publicEvent) {}

    /**
     * @return array{
     *     event: array<string, mixed>,
     *     package: array{bib: string|null, person: int|null}|null,
     *     photos: list<array<string, mixed>>,
     *     otherPhotos: list<array<string, mixed>>,
     * }
     */
    public function handle(Event $event, SelfieMatch $match): array
    {
        $person = $this->person($event, $match);
        $bib = $person?->bib_number;

        $photos = Photo::query()
            ->whereBelongsTo($event)
            ->where('status', PhotoStatus::Ready)
            ->where(fn (Builder $found) => $found
                ->whereHas('faceDetections', fn (Builder $faces) => $faces->where(fn (Builder $theirs) => $theirs
                    ->whereIn('face_person_id', $match->people)
                    ->orWhereIn('id', $match->faces)))
                ->when($bib !== null, fn (Builder $query) => $query->orWhereHas('bibDetections', fn (Builder $detections) => $detections
                    ->where('bib_number', $bib)
                    ->where('status', BibDetectionStatus::Confirmed))))
            ->with([
                'photographer.photographerProfile',
                'faceDetections:id,photo_id,face_person_id',
                'bibDetections' => fn (Relation $detections) => $detections->select(['id', 'photo_id', 'face_detection_id', 'bib_number', 'status'])->where('status', BibDetectionStatus::Confirmed),
            ])
            ->orderByRaw('taken_at is null, taken_at')
            ->orderBy('id')
            ->get();

        // Lo que cubre el paquete, con la fórmula de acceso (§7, PackagePhotos):
        // las fotos de su cara y las de su dorsal leído sin cara (1.36). Las
        // de su número unido a la cara de otro quedan aparte, sueltas.
        [$covered, $others] = $photos->partition(fn (Photo $photo): bool => $person !== null && (
            $photo->faceDetections->contains(fn (FaceDetection $face): bool => $face->face_person_id === $person->id)
            || ($bib !== null && $photo->bibDetections->contains(
                fn (BibDetection $detection): bool => $detection->bib_number === $bib && $detection->face_detection_id === null,
            ))
        ));

        $present = fn (Photo $photo): array => PublicPhoto::present($photo, $event->name);

        return [
            'event' => $this->publicEvent->summary($event),
            // Un paquete que no cubre ninguna foto no se ofrece (el evento borró
            // sus caras, 1.11d), ni uno con menos fotos que el mínimo (1.40):
            // esas se compran sueltas. El carrito lo vuelve a revisar (PriceCart).
            'package' => $person !== null && $covered->isNotEmpty() && $covered->count() >= $event->packageMinPhotosAt()
                ? ['bib' => $bib, 'person' => $person->id]
                : null,
            'photos' => array_values($covered->map($present)->all()),
            'otherPhotos' => array_values($others->map($present)->all()),
        ];
    }

    /**
     * Su persona: la de la coincidencia más parecida que todavía existe
     * (una persona que se queda sin caras se borra, 1.11b).
     */
    public function person(Event $event, SelfieMatch $match): ?FacePerson
    {
        if ($match->people === []) {
            return null;
        }

        $people = FacePerson::query()->whereBelongsTo($event)->whereKey($match->people)->get()->keyBy('id');

        foreach ($match->people as $id) {
            if ($people->has($id)) {
                return $people->get($id);
            }
        }

        return null;
    }
}
