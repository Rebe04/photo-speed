<?php

namespace Database\Factories;

use App\Models\FaceDetection;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Cara nítida de una foto, sin persona.
 *
 * @extends Factory<FaceDetection>
 */
class FaceDetectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'photo_id' => fn (): int => Photo::factory()->ready()->create()->id,
            'rekognition_face_id' => fn (): string => (string) Str::uuid(),
            'bbox' => ['left' => 0.45, 'top' => 0.2, 'width' => 0.05, 'height' => 0.08],
            'sharpness' => 9000,
            'width_px' => 96,
        ];
    }
}
