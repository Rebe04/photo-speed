<?php

namespace App\Actions\Purchases;

use App\Enums\PhotoArchiveStatus;
use App\Jobs\BuildPhotoArchiveJob;
use App\Models\Event;
use App\Models\PhotoArchive;
use App\Models\User;
use App\Support\PhotoAccess;
use Illuminate\Support\Facades\Cache;

/**
 * Pide el ZIP con todas las fotos que la cuenta compró en un evento
 * (docs/ESPECIFICACION.md §4.3, tarea 2.11): las mismas que se descargan una
 * a una en «Mis compras», con la fórmula de acceso. Si ya hay un ZIP listo o
 * armándose con esas mismas fotos, es ese; si cambiaron (llegaron fotos al
 * paquete), se arma uno nuevo.
 */
class RequestPhotoArchive
{
    public function handle(User $buyer, Event $event): PhotoArchive
    {
        $photoIds = $this->photoIds($buyer, $event);

        abort_if($photoIds === [], 404);

        // Dos toques seguidos piden un solo ZIP.
        return Cache::lock("photo-archive:{$buyer->id}:{$event->id}", 10)->block(5, function () use ($buyer, $event, $photoIds): PhotoArchive {
            $current = $this->current($buyer, $event, $photoIds);

            if ($current !== null && $current->status !== PhotoArchiveStatus::Failed) {
                return $current;
            }

            $archive = PhotoArchive::query()->forceCreate([
                'user_id' => $buyer->id,
                'event_id' => $event->id,
                'status' => PhotoArchiveStatus::Pending,
                'photo_ids' => $photoIds,
                'photo_ids_hash' => PhotoArchive::hashOf($photoIds),
            ]);

            BuildPhotoArchiveJob::dispatch($archive);

            return $archive;
        });
    }

    /**
     * El último ZIP con estas fotos que todavía cuenta: listo y en Spaces,
     * armándose, o el que falló (para decirlo y dejar pedirlo otra vez).
     *
     * @param  list<int>  $photoIds
     */
    public function current(User $buyer, Event $event, array $photoIds): ?PhotoArchive
    {
        $archive = PhotoArchive::query()
            ->where('user_id', $buyer->id)
            ->where('event_id', $event->id)
            ->where('photo_ids_hash', PhotoArchive::hashOf($photoIds))
            ->latest('id')
            ->first();

        if ($archive === null) {
            return null;
        }

        return $archive->isAvailable() || $archive->isPending() || $archive->status === PhotoArchiveStatus::Failed
            ? $archive
            : null;
    }

    /**
     * Las fotos que la cuenta puede descargar en el evento, ordenadas.
     *
     * @return list<int>
     */
    public function photoIds(User $buyer, Event $event): array
    {
        return array_values(PhotoAccess::forBuyer($buyer, $event->id)
            ->orderBy('photos.id')
            ->pluck('photos.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }
}
