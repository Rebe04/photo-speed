<?php

namespace App\Enums;

use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Apartados de «Mis fotos» del fotógrafo (docs/ESPECIFICACION.md §8, tarea
 * 1.17b). Las duplicadas no están en ninguno: el pipeline las descartó y
 * solo se cuentan.
 *
 * - All: todas las que subió, menos las duplicadas y las ocultas.
 * - Identified: listas, con algún dorsal confirmado.
 * - Unidentified: listas, sin dorsal confirmado (§4.3). Se venden sueltas.
 * - Processing: todavía en el pipeline (sin procesar o sin leer los dorsales).
 * - Failed: el archivo no es una foto legible.
 */
enum PhotographerPhotoFilter: string
{
    case All = 'all';
    case Identified = 'identified';
    case Unidentified = 'unidentified';
    case Processing = 'processing';
    case Failed = 'failed';

    /**
     * @param  Builder<Photo>  $query
     */
    public function apply(Builder $query): void
    {
        match ($this) {
            self::All => $query->whereNotIn('status', [PhotoStatus::Duplicate, PhotoStatus::Hidden]),
            self::Identified => $query->where('status', PhotoStatus::Ready)
                ->whereHas('bibDetections', fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Confirmed)),
            self::Unidentified => $query->unidentified(),
            self::Processing => $query->whereIn('status', [PhotoStatus::Uploaded, PhotoStatus::Processed]),
            self::Failed => $query->where('status', PhotoStatus::Failed),
        };
    }
}
