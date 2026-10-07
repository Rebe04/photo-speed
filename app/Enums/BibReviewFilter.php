<?php

namespace App\Enums;

use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Apartados de la identificación de dorsales (docs/ESPECIFICACION.md §5,
 * tarea 1.11). Los dos primeros son las fotos pendientes.
 *
 * - Suggested: con alguna lectura dudosa del OCR por resolver, también si ya
 *   tienen otro dorsal confirmado: una foto puede tener a varios competidores.
 * - Unsuggested: no identificadas sin nada que resolver (el OCR no leyó nada,
 *   o ya se rechazó lo que sugirió).
 * - WithoutBib: no identificadas que alguien marcó como revisadas sin dorsal visible.
 * - All: todas las fotos listas, también las identificadas, para corregirlas.
 */
enum BibReviewFilter: string
{
    case Suggested = 'suggested';
    case Unsuggested = 'unsuggested';
    case WithoutBib = 'without-bib';
    case All = 'all';

    /**
     * @param  Builder<Photo>  $query
     */
    public function apply(Builder $query): void
    {
        $suggested = fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Suggested);

        match ($this) {
            self::Suggested => $query->where('status', PhotoStatus::Ready)->whereHas('bibDetections', $suggested),
            self::Unsuggested => $query->pendingBibReview()->whereDoesntHave('bibDetections', $suggested),
            self::WithoutBib => $query->unidentified()->whereNotNull('bibs_reviewed_at'),
            self::All => $query->where('status', PhotoStatus::Ready),
        };
    }
}
