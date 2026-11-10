<?php

namespace Database\Factories;

use App\Enums\CoverStatus;
use App\Enums\HomeSection;
use App\Models\HomeImage;
use App\Support\HomeImages;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Una foto de «Instantes» lista, salvo que un estado diga otra cosa.
 *
 * @extends Factory<HomeImage>
 */
class HomeImageFactory extends Factory
{
    protected $model = HomeImage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section' => HomeSection::Moment,
            'position' => 0,
            'status' => CoverStatus::Ready,
            'original_path' => HomeImages::originalPath((string) Str::uuid(), 'jpg'),
            'original_width' => 3000,
            'original_height' => 2000,
            'crop' => null,
            'processing_token' => null,
            'path' => HomeImages::DIRECTORY.'/'.Str::lower(Str::random(12)),
            'width' => 3000,
            'height' => 2000,
            'alt' => 'Ciclista en la recta final',
            'credit_author' => 'Esteban Benítez',
        ];
    }

    public function hero(): static
    {
        return $this->state(fn (): array => [
            'section' => HomeSection::Hero,
            'original_width' => 3600,
            'original_height' => 2400,
            'crop' => [0.2778, 0.0, 0.4444, 1.0],
            'width' => 1600,
            'height' => 2400,
            'caption' => 'Media Maratón del Meta · 4 de octubre',
            'exposure' => 'f/3.5 · 1/320 s · ISO 500 · 85 mm',
        ]);
    }

    public function how(): static
    {
        return $this->state(fn (): array => [
            'section' => HomeSection::How,
            'crop' => [0.1667, 0.0, 0.6667, 1.0],
            'width' => 2000,
            'height' => 2000,
            'bib' => '2381',
            'bib_box' => [0.37, 0.71, 0.25, 0.21],
        ]);
    }

    /**
     * Recién subida: todavía sin versiones.
     */
    public function processing(): static
    {
        return $this->state(fn (): array => [
            'status' => CoverStatus::Processing,
            'processing_token' => Str::random(32),
            'original_width' => null,
            'original_height' => null,
            'path' => null,
            'width' => null,
            'height' => null,
        ]);
    }
}
