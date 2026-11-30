<?php

namespace App\Actions\Faces;

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\BibDetection;
use App\Models\Event;
use App\Models\FacePerson;
use App\Models\Photo;
use App\Support\BoundingBox;
use App\Support\FaceBibPlan;
use App\Support\FaceBibPlanner;
use Illuminate\Support\Facades\DB;

/**
 * Identificación por cara y dorsal de un evento (docs/ESPECIFICACION.md
 * §5.1, tarea 1.11c). Calcula el plan con todo el evento (FaceBibPlanner) y
 * escribe solo lo que cambia, foto por foto y con la foto bloqueada, porque
 * el organizador o el admin pueden estar revisándola (1.11). Repetirla sin
 * datos nuevos no cambia nada.
 *
 * No corre en un evento con los datos faciales borrados (1.11d): sin caras
 * desharía los dorsales de origen `face`, que se conservan. Por lo mismo, no
 * toca los dorsales ni el de la persona de quien borró sus caras con
 * «borrar mis datos» (`face_erased_at`, `faces_erased_at`).
 *
 * @phpstan-import-type Reading from FaceBibPlanner
 * @phpstan-import-type Face from FaceBibPlanner
 * @phpstan-import-type FaceBib from FaceBibPlan
 */
class IdentifyBibsByFace
{
    /**
     * Segundos para escribir los cambios, menos que el tiempo del job. En un
     * evento grande la primera vuelta puede cambiar decenas de miles de
     * fotos: se corta aquí y la vuelta siguiente sigue donde quedó, porque
     * cada foto se escribe en su propia transacción.
     */
    public const int WRITE_SECONDS = 45;

    public function __construct(private FaceBibPlanner $planner) {}

    /**
     * @return bool si terminó; si no, hay que pedir otra vuelta
     */
    public function handle(Event $event, int $writeSeconds = self::WRITE_SECONDS): bool
    {
        $startedAt = now();
        $deadline = microtime(true) + $writeSeconds;

        if ($this->facesDeleted($event)) {
            return true;
        }

        $readings = $this->readings($event);
        $withoutBib = $this->withoutBib($event);
        // El rango de ahora, no el de cuando se leyeron las fotos (§5).
        $rules = $event->rules()->first();
        $plan = $this->planner->plan($readings, $this->faces($event), $withoutBib, $rules?->bib_min, $rules?->bib_max, $rules?->bib_digits, $this->assigned($event));

        // El borrado marca el evento antes de borrar las caras: si empezó
        // mientras se leían, el plan pudo verlas a medias.
        if ($this->facesDeleted($event)) {
            return true;
        }

        $changes = $this->changes($readings, $plan, array_flip($withoutBib));
        unset($readings);

        foreach ($changes as $photoId => $photoChanges) {
            if (microtime(true) > $deadline) {
                return false;
            }

            $this->apply($photoId, $photoChanges);
        }

        $this->savePersonBibs($event, $plan);

        Event::query()->whereKey($event->id)->toBase()->update(['bibs_identified_at' => $startedAt]);

        return true;
    }

    /**
     * Se lee de la base cada vez: el borrado puede empezar mientras corre.
     *
     * @phpstan-impure
     */
    private function facesDeleted(Event $event): bool
    {
        return Event::query()->whereKey($event->id)->whereNotNull('faces_deleted_at')->exists();
    }

    /**
     * @return list<Reading>
     */
    private function readings(Event $event): array
    {
        $readings = [];

        DB::table('bib_detections')
            ->join('photos', 'photos.id', '=', 'bib_detections.photo_id')
            ->where('photos.event_id', $event->id)
            ->where('photos.status', PhotoStatus::Ready->value)
            // Sin cara de la que salieron: el plan los borraría.
            ->whereNull('bib_detections.face_erased_at')
            ->select([
                'bib_detections.id', 'bib_detections.photo_id', 'bib_detections.face_detection_id',
                'bib_detections.bib_number', 'bib_detections.detected_text', 'bib_detections.confidence', 'bib_detections.bbox',
                'bib_detections.source', 'bib_detections.status', 'bib_detections.reviewed_by',
            ])
            ->orderBy('bib_detections.id')
            ->cursor()
            ->each(function (object $row) use (&$readings): void {
                /** @var object{id: int, photo_id: int, face_detection_id: int|null, bib_number: string, detected_text: string|null, confidence: int|null, bbox: string|null, source: string, status: string, reviewed_by: int|null} $row */
                $readings[] = [
                    'id' => (int) $row->id,
                    'photo_id' => (int) $row->photo_id,
                    'face_detection_id' => $row->face_detection_id !== null ? (int) $row->face_detection_id : null,
                    'bib_number' => $row->bib_number,
                    'detected_text' => $row->detected_text,
                    'confidence' => $row->confidence !== null ? (int) $row->confidence : null,
                    'bbox' => $row->bbox !== null ? BoundingBox::fromStored(json_decode($row->bbox, true)) : null,
                    'source' => BibDetectionSource::from($row->source),
                    'status' => BibDetectionStatus::from($row->status),
                    'reviewed' => $row->reviewed_by !== null,
                ];
            });

        return $readings;
    }

    /**
     * @return list<Face>
     */
    private function faces(Event $event): array
    {
        $faces = [];

        DB::table('face_detections')
            ->join('photos', 'photos.id', '=', 'face_detections.photo_id')
            ->where('photos.event_id', $event->id)
            ->where('photos.status', PhotoStatus::Ready->value)
            ->whereNotNull('face_detections.face_person_id')
            ->orderBy('face_detections.id')
            ->select(['face_detections.id', 'face_detections.photo_id', 'face_detections.face_person_id'])
            ->cursor()
            ->each(function (object $row) use (&$faces): void {
                /** @var object{id: int, photo_id: int, face_person_id: int} $row */
                $faces[] = [
                    'id' => (int) $row->id,
                    'photo_id' => (int) $row->photo_id,
                    'face_person_id' => (int) $row->face_person_id,
                ];
            });

        return $faces;
    }

    /**
     * Los dorsales que el organizador o el admin les asignaron a las
     * personas del evento (1.35).
     *
     * @return array<int, string> persona => dorsal
     */
    private function assigned(Event $event): array
    {
        /** @var array<int, string> */
        return FacePerson::query()
            ->where('event_id', $event->id)
            ->whereNotNull('assigned_bib_number')
            ->pluck('assigned_bib_number', 'id')
            ->map(fn (mixed $bib): string => (string) $bib)
            ->all();
    }

    /**
     * @return list<int>
     */
    private function withoutBib(Event $event): array
    {
        return array_values(Photo::query()
            ->where('event_id', $event->id)
            ->where('status', PhotoStatus::Ready)
            ->whereNotNull('bibs_reviewed_at')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Lo que cambia, por foto. Solo filas sin revisar: lo que decidió una
     * persona no se toca.
     *
     * @param  list<Reading>  $readings
     * @param  array<int, int>  $withoutBib
     * @return array<int, list<array{update: int, status: BibDetectionStatus}|array{delete: int}|array{faceBib: FaceBib, replaces: int|null}>>
     */
    private function changes(array $readings, FaceBibPlan $plan, array $withoutBib): array
    {
        $changes = [];
        $existing = [];

        foreach ($readings as $reading) {
            $key = FaceBibPlan::key($reading['photo_id'], $reading['bib_number']);
            $existing[$key] = true;

            if ($reading['reviewed'] || isset($withoutBib[$reading['photo_id']])) {
                continue;
            }

            if ($reading['source'] === BibDetectionSource::Ocr) {
                $status = $plan->readingStatuses[$reading['id']] ?? null;

                if ($status !== null && $status !== $reading['status']) {
                    $changes[$reading['photo_id']][] = ['update' => $reading['id'], 'status' => $status];
                }
            } elseif ($reading['source'] === BibDetectionSource::Face) {
                $faceBib = $plan->faceBibs[$key] ?? null;

                if ($faceBib === null) {
                    $changes[$reading['photo_id']][] = ['delete' => $reading['id']];
                } elseif ($faceBib['status'] !== $reading['status'] || $faceBib['face_detection_id'] !== $reading['face_detection_id'] || $faceBib['bbox'] != $reading['bbox']) {
                    $changes[$reading['photo_id']][] = ['faceBib' => $faceBib, 'replaces' => $reading['id']];
                }
            }
        }

        foreach ($plan->faceBibs as $key => $faceBib) {
            if (! isset($existing[$key])) {
                $changes[$faceBib['photo_id']][] = ['faceBib' => $faceBib, 'replaces' => null];
            }
        }

        return $changes;
    }

    /**
     * @param  list<array{update: int, status: BibDetectionStatus}|array{delete: int}|array{faceBib: FaceBib, replaces: int|null}>  $changes
     */
    private function apply(int $photoId, array $changes): void
    {
        DB::transaction(function () use ($photoId, $changes): void {
            $photo = Photo::query()->whereKey($photoId)->lockForUpdate()->first();

            // Mientras se calculaba, alguien pudo marcarla sin dorsal visible.
            if ($photo === null || $photo->status !== PhotoStatus::Ready || $photo->bibs_reviewed_at !== null) {
                return;
            }

            $rows = $photo->bibDetections()->lockForUpdate()->get();
            $byId = $rows->keyBy('id');
            $byNumber = $rows->keyBy('bib_number');

            foreach ($changes as $change) {
                if (isset($change['update'])) {
                    $row = $this->untouched($byId->get($change['update']), BibDetectionSource::Ocr);
                    $row?->forceFill(['status' => $change['status']])->save();
                } elseif (isset($change['delete'])) {
                    $this->untouched($byId->get($change['delete']), BibDetectionSource::Face)?->delete();
                } elseif ($change['replaces'] !== null) {
                    $this->untouched($byId->get($change['replaces']), BibDetectionSource::Face)?->forceFill([
                        'face_detection_id' => $change['faceBib']['face_detection_id'],
                        'bbox' => $change['faceBib']['bbox'],
                        'status' => $change['faceBib']['status'],
                    ])->save();
                } elseif (! $byNumber->has($change['faceBib']['bib_number'])) {
                    $photo->bibDetections()->forceCreate([
                        'bib_number' => $change['faceBib']['bib_number'],
                        'face_detection_id' => $change['faceBib']['face_detection_id'],
                        'confidence' => null,
                        'bbox' => $change['faceBib']['bbox'],
                        'source' => BibDetectionSource::Face,
                        'status' => $change['faceBib']['status'],
                    ]);
                }
            }
        });
    }

    /**
     * La fila, si sigue como la dejó el sistema: nadie la revisó mientras
     * se calculaba el plan, ni borró la cara de la que salió.
     */
    private function untouched(?BibDetection $row, BibDetectionSource $source): ?BibDetection
    {
        return $row !== null && $row->reviewed_by === null && $row->face_erased_at === null && $row->source === $source ? $row : null;
    }

    private function savePersonBibs(Event $event, FaceBibPlan $plan): void
    {
        FacePerson::query()
            ->where('event_id', $event->id)
            // Sin caras se quedaría sin dorsal: lo conserva.
            ->whereNull('faces_erased_at')
            ->select(['id', 'bib_number'])
            ->lazyById()
            ->each(function (FacePerson $person) use ($plan): void {
                $bib = $plan->personBibs[$person->id] ?? null;

                if ($person->bib_number !== $bib) {
                    FacePerson::query()->whereKey($person->id)->update(['bib_number' => $bib]);
                }
            });
    }
}
