<?php

namespace App\Enums;

/**
 * De dónde salió el dorsal de una foto (docs/ESPECIFICACION.md §5).
 *
 * - Ocr: lo leyó DetectBibsJob con Rekognition (tarea 1.10).
 * - Manual: lo escribió o confirmó el organizador del evento o el admin (1.11).
 * - Face: por reconocimiento facial (Fase 2).
 */
enum BibDetectionSource: string
{
    case Ocr = 'ocr';
    case Manual = 'manual';
    case Face = 'face';
}
