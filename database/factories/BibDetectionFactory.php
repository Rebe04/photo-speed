<?php

namespace Database\Factories;

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Models\BibDetection;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Dorsal confirmado que leyó el OCR.
 *
 * @extends Factory<BibDetection>
 */
class BibDetectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'photo_id' => Photo::factory(),
            'bib_number' => (string) fake()->unique()->numberBetween(1, 9999),
            'confidence' => 9500,
            'bbox' => ['left' => 0.4, 'top' => 0.5, 'width' => 0.1, 'height' => 0.06],
            'source' => BibDetectionSource::Ocr,
            'status' => BibDetectionStatus::Confirmed,
        ];
    }

    /**
     * Puesto a mano por el organizador o el admin (1.11).
     */
    public function manual(): static
    {
        return $this->state(fn (): array => [
            'confidence' => null,
            'bbox' => null,
            'source' => BibDetectionSource::Manual,
        ]);
    }
}
