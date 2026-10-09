<?php

namespace App\Enums;

/**
 * Estado de una foto en el pipeline (docs/ESPECIFICACION.md §5).
 *
 * - Uploaded: el fotógrafo confirmó la subida (tarea 1.7); espera ProcessPhotoJob.
 * - Processed: ya tiene thumb y preview con marca de agua (1.9); espera
 *   DetectBibsJob.
 *   Si el job de cualquiera de los dos pasos se pierde o agota sus reintentos,
 *   la foto se queda en su estado hasta que `photos:requeue-stuck` la vuelve
 *   a encolar (1.10b).
 * - Ready: ya pasó por la lectura de dorsales (1.10), con o sin dorsales.
 *   Sin un dorsal confirmado es una foto no identificada. Ya se vende;
 *   después IndexFacesJob registra sus caras (1.11b, `faces_indexed_at`).
 *   Si ese job se pierde, `photos:requeue-stuck` también la rescata.
 * - Failed: el archivo no es una foto legible. Libera su cupo y conserva el
 *   original para revisar qué llegó.
 * - Duplicate: la misma foto ya estaba subida por ese fotógrafo en el evento
 *   (1.9). Se borra su original y libera su cupo; la fila queda para que el
 *   subidor no la vuelva a subir.
 * - Hidden: no se muestra ni se vende.
 */
enum PhotoStatus: string
{
    case Uploaded = 'uploaded';
    case Processed = 'processed';
    case Ready = 'ready';
    case Failed = 'failed';
    case Duplicate = 'duplicate';
    case Hidden = 'hidden';
}
