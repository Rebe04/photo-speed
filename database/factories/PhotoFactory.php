<?php

namespace Database\Factories;

use App\Enums\PhotoStatus;
use App\Models\EventPhotographer;
use App\Models\Photo;
use App\Support\EventPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Foto recién subida, de un fotógrafo aprobado en un evento publicado. El
 * original no existe en el disco.
 *
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => fn (): int => EventPhotographer::factory()->create()->event_id,
            'photographer_id' => fn (array $attributes): int => EventPhotographer::query()
                ->where('event_id', $attributes['event_id'])
                ->firstOrFail()
                ->user_id,
            'original_path' => fn (array $attributes): string => EventPhoto::originalPath(
                $attributes['event_id'],
                $attributes['photographer_id'],
                (string) Str::uuid(),
            ),
            'original_name' => fn (): string => 'IMG_'.fake()->unique()->numerify('####').'.jpg',
            'size_bytes' => 12_000_000,
            'status' => PhotoStatus::Uploaded,
        ];
    }

    /**
     * Subida por el fotógrafo de esta inscripción, en su evento.
     */
    public function uploadedBy(EventPhotographer $enrollment): static
    {
        return $this->state(fn (): array => [
            'event_id' => $enrollment->event_id,
            'photographer_id' => $enrollment->user_id,
        ]);
    }
}
