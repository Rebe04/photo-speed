<?php

namespace App\Actions\Home;

use App\Enums\HomeSection;
use App\Models\HomeImage;
use App\Support\HomeImages;
use App\Support\Media;

/**
 * Props del gestor de contenidos del inicio (resources/js/pages/admin/home-content.tsx).
 * El original se ve con una URL temporal para recortarlo: es privado.
 */
class GetHomeContentEditor
{
    private const int ORIGINAL_URL_MINUTES = 60;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        return [
            'hero' => $this->single(HomeSection::Hero),
            'how' => $this->single(HomeSection::How),
            'moments' => HomeImage::query()->inSection(HomeSection::Moment)->get()
                ->map(fn (HomeImage $image): array => $this->image($image))
                ->values()
                ->all(),
            'limits' => [
                'mimeTypes' => array_keys(HomeImages::MIME_TYPES),
                'maxBytes' => HomeImages::MAX_BYTES,
                'minWidth' => HomeImages::MIN_WIDTH,
                'minCroppedWidth' => HomeImages::MIN_CROPPED_WIDTH,
                'maxMoments' => HomeImages::MAX_MOMENTS,
            ],
        ];
    }

    /**
     * La foto más reciente del bloque y si el inicio sigue mostrando una
     * anterior (la nueva se procesa, falló o le faltan datos).
     *
     * @return array{image: array<string, mixed>|null, showsPrevious: bool}
     */
    private function single(HomeSection $section): array
    {
        $images = HomeImage::query()->where('section', $section)->orderByDesc('id')->get();
        $latest = $images->first();

        return [
            'image' => $latest !== null ? $this->image($latest) : null,
            'showsPrevious' => $latest !== null && ! $latest->isPublishable()
                && $images->skip(1)->contains(fn (HomeImage $image): bool => $image->isPublishable()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function image(HomeImage $image): array
    {
        $hasOriginal = $image->original_width !== null && $image->original_height !== null;

        return [
            'id' => $image->id,
            'section' => $image->section->value,
            'status' => $image->status->value,
            'picture' => HomeImages::picture($image),
            'original' => $hasOriginal ? [
                'url' => Media::disk()->temporaryUrl($image->original_path, now()->addMinutes(self::ORIGINAL_URL_MINUTES)),
                'width' => $image->original_width,
                'height' => $image->original_height,
            ] : null,
            'aspect' => $image->section->aspect(),
            'crop' => $image->crop,
            'alt' => $image->alt,
            'creditAuthor' => $image->credit_author,
            'sport' => $image->sport,
            'caption' => $image->caption,
            'exposure' => $image->exposure,
            'bib' => $image->bib,
            'bibBox' => $image->bib_box,
            'publishable' => $image->isPublishable(),
        ];
    }
}
