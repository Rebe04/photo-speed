<?php

namespace App\Enums;

/**
 * De dónde salió el dorsal de una foto (docs/ESPECIFICACION.md §5).
 *
 * - Ocr: lo leyó DetectBibsJob con Rekognition (tarea 1.10).
 * - Manual: lo escribió o confirmó el organizador del evento o el admin (1.11).
 * - Face: lo dio la identificación por cara, porque la cara de la persona
 *   sale en la foto (1.11c).
 */
enum BibDetectionSource: string
{
    case Ocr = 'ocr';
    case Manual = 'manual';
    case Face = 'face';
}
