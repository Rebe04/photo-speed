<?php

namespace App\Actions\Bibs;

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FacePerson;
use Illuminate\Database\Eloquent\Builder;

/**
 * «Personas del dorsal» (docs/ESPECIFICACION.md §5.1, tarea 1.37): desde la
 * revisión, el organizador o el admin buscan un dorsal y ven las personas que
 * lo tienen, para abrir sus caras y separar las que no son. Cuenta la que lo
 * tiene asignado a mano (primero), la que lo recibió de la cara y la que lo
 * tiene leído sobre alguna de sus caras, de la que más veces lo tiene leído a
 * la que menos.
 */
class GetBibPeople
{
    public const int MAX_PEOPLE = 24;

    public function __construct(private GetPersonFaces $personFaces) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function handle(Event $event, string $bib): array
    {
        $read = BibDetection::query()
            ->join('photos', 'photos.id', '=', 'bib_detections.photo_id')
            ->join('face_detections', 'face_detections.id', '=', 'bib_detections.face_detection_id')
            ->where('photos.event_id', $event->id)
            ->where('photos.status', PhotoStatus::Ready)
            ->where('bib_detections.bib_number', $bib)
            ->where('bib_detections.source', '!=', BibDetectionSource::Face)
            ->where('bib_detections.status', '!=', BibDetectionStatus::Rejected)
            ->whereNotNull('face_detections.face_person_id')
            ->distinct()
            ->pluck('face_detections.face_person_id');

        $people = FacePerson::query()
            ->whereBelongsTo($event)
            ->where(fn (Builder $people) => $people
                ->where('assigned_bib_number', $bib)
                ->orWhere('bib_number', $bib)
                ->orWhereIn('id', $read))
            ->orderBy('id')
            ->limit(self::MAX_PEOPLE)
            ->get()
            ->map(fn (FacePerson $person): array => $this->personFaces->summary($person, $bib))
            ->filter(fn (array $person): bool => $person['faceCount'] > 0)
            // La asignada a mano primero: es la que se confirmó que lo lleva.
            ->sortBy([['assigned', 'desc'], ['readCount', 'desc'], ['faceCount', 'desc']]);

        return array_values($people->all());
    }
}
