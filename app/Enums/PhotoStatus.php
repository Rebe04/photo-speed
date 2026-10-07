<?php

namespace App\Enums;

/**
 * Estado de una foto en el pipeline (docs/ESPECIFICACION.md §5).
 *
 * - Uploaded: el fotógrafo confirmó la subida (tarea 1.7); espera ProcessPhotoJob.
 * - Processed: ya tiene thumb y preview con marca de agua (1.9).
 * - Ready: ya pasó por la lectura de dorsales (1.10).
 * - Failed: el pipeline no la pudo procesar.
 * - Hidden: no se muestra ni se vende.
 */
enum PhotoStatus: string
{
    case Uploaded = 'uploaded';
    case Processed = 'processed';
    case Ready = 'ready';
    case Failed = 'failed';
    case Hidden = 'hidden';
}
