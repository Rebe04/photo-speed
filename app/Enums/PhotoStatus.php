<?php

namespace App\Enums;

/**
 * Estado de una foto en el pipeline (docs/ESPECIFICACION.md §5).
 *
 * - Uploaded: el fotógrafo confirmó la subida (tarea 1.7); espera ProcessPhotoJob.
 * - Processed: ya tiene thumb y preview con marca de agua (1.9); espera
 *   DetectBibsJob. Si Rekognition no respondió, se queda aquí hasta que
 *   `photos:detect-bibs` la vuelve a encolar.
 * - Ready: ya pasó por la lectura de dorsales (1.10), con o sin dorsales.
 *   Sin un dorsal confirmado es una foto no identificada.
 * - Failed: el pipeline no la pudo procesar. Si el archivo no es una foto
 *   legible, libera su cupo; si falló la infraestructura, no (se puede
 *   reprocesar).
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
