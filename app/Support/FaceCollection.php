<?php

namespace App\Support;

/**
 * Colección de Rekognition de un evento (docs/ESPECIFICACION.md §5.1): ahí
 * guarda Rekognition los vectores de las caras de sus fotos. Una por evento,
 * para borrarla entera a los 90 días del fin de ventas (§6, tarea 1.11d).
 */
class FaceCollection
{
    /**
     * Lleva el entorno: local y producción pueden compartir la cuenta de AWS
     * sin mezclar ni borrar las caras del otro.
     */
    public static function id(int $eventId): string
    {
        return sprintf('%s-%s-event-%d', config('services.rekognition.collection_id'), app()->environment(), $eventId);
    }
}
