<?php

namespace App\Actions\Sales;

use App\Models\Entitlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Antes de borrar caras (docs/ESPECIFICACION.md §6 y §7, tareas 1.11d y
 * 1.15): copia a `entitlement_photos` las fotos donde sale la cara de cada
 * paquete por cara de esas personas. Sin la cara, la fórmula de acceso ya
 * no las encontraría y el comprador perdería lo que pagó.
 *
 * Va antes de borrar las filas de `face_detections`. Repetirla no hace daño.
 */
class CopyFacePackagePhotos
{
    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $people  una consulta que elige los ids de las personas
     * @return int las fotos copiadas
     */
    public function handle(Builder $people): int
    {
        $now = now();

        return DB::table('entitlement_photos')->insertOrIgnoreUsing(
            ['entitlement_id', 'photo_id', 'created_at', 'updated_at'],
            Entitlement::query()
                ->join('face_detections', 'face_detections.face_person_id', '=', 'entitlements.face_person_id')
                ->whereIn('entitlements.face_person_id', $people)
                ->select(['entitlements.id', 'face_detections.photo_id'])
                ->selectRaw('?::timestamp, ?::timestamp', [$now, $now])
                ->distinct()
                ->toBase(),
        );
    }

    /**
     * Las de todos los paquetes por cara del evento (DeleteEventFaceData).
     */
    public function forEvent(int $eventId): int
    {
        return $this->handle(Entitlement::query()->select('face_person_id')->where('event_id', $eventId)->whereNotNull('face_person_id'));
    }
}
