<?php

namespace App\Support;

use App\Enums\BibDetectionStatus;

/**
 * Cómo deberían quedar los dorsales que pone el sistema en un evento, según
 * la identificación por cara (FaceBibPlanner, tarea 1.11c).
 *
 * @phpstan-import-type Box from BoundingBox
 *
 * @phpstan-type FaceBib array{photo_id: int, bib_number: string, face_detection_id: int, bbox: Box|null, status: BibDetectionStatus}
 */
final readonly class FaceBibPlan
{
    /**
     * @param  array<int, BibDetectionStatus>  $readingStatuses  id de cada lectura del OCR sin revisar => su estado
     * @param  array<string, FaceBib>  $faceBibs  "foto:dorsal" => dorsal con origen `face`
     * @param  array<int, string|null>  $personBibs  id de la persona => su dorsal firme
     */
    public function __construct(
        public array $readingStatuses,
        public array $faceBibs,
        public array $personBibs,
    ) {}

    public static function key(int $photoId, string $bibNumber): string
    {
        return "{$photoId}:{$bibNumber}";
    }
}
