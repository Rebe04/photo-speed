<?php

namespace App\Jobs;

use App\Enums\CoverStatus;
use App\Enums\HomeSection;
use App\Models\HomeImage;
use App\Support\HomeImages;
use App\Support\Images;
use App\Support\Media;
use App\Support\PhotoExif;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\DecoderException;
use Throwable;

/**
 * Genera las versiones WebP públicas de una foto del inicio (1.24), ya
 * recortadas, desde el original privado que subió el admin.
 *
 * - Sin recorte guardado, usa el más grande con la proporción del bloque,
 *   centrado, y lo guarda para que el admin lo ajuste.
 * - Cada subida o recorte trae un token: si mientras tanto llegó otro, este
 *   job no cuenta y borra lo que hizo.
 * - En el hero y «Así de rápido», al quedar lista reemplaza a las anteriores.
 * - Un archivo que no es imagen, o que queda muy pequeño, deja la foto en
 *   `failed` sin reintentos; el inicio sigue con la anterior.
 */
#[DeleteWhenMissingModels]
class ProcessHomeImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public HomeImage $image, public string $token)
    {
        $this->onQueue('images');
    }

    public function handle(): void
    {
        $image = $this->image->fresh();

        if ($image === null || $image->processing_token !== $this->token) {
            return;
        }

        $disk = Media::disk();
        $bytes = $disk->exists($image->original_path) ? (string) $disk->get($image->original_path) : '';

        try {
            $original = Images::manager()->decodeBinary($bytes);
        } catch (DecoderException) {
            $this->markFailed($image);

            return;
        }

        $width = $original->width();
        $height = $original->height();

        if ($width < HomeImages::MIN_WIDTH) {
            $this->markFailed($image);

            return;
        }

        $crop = $image->crop ?? HomeImages::defaultCrop($image->section->aspect(), $width, $height);
        $picture = clone $original;

        if ($crop !== null) {
            [$x, $y, $cropWidth, $cropHeight] = $this->pixels($crop, $width, $height);
            $picture->crop($cropWidth, $cropHeight, $x, $y);
        }

        if ($picture->width() < HomeImages::MIN_CROPPED_WIDTH) {
            $this->markFailed($image);

            return;
        }

        $exposure = $image->section === HomeSection::Hero && blank($image->exposure) ? $this->exposure($bytes) : null;
        $base = HomeImages::DIRECTORY.'/'.Str::lower(Str::random(12));

        foreach (HomeImages::widthsFor($picture->width()) as $variantWidth) {
            $variant = (clone $picture)->scale(width: $variantWidth);

            Images::stripMetadataKeepingProfile($variant);

            $disk->put(
                HomeImages::variantPath($base, $variantWidth),
                (string) $variant->encode(new WebpEncoder(
                    quality: $variantWidth >= 1080 ? Images::QUALITY_LARGE : Images::QUALITY_SMALL,
                    strip: false,
                )),
                ['visibility' => 'public', 'CacheControl' => 'public, max-age=31536000, immutable'],
            );
        }

        /** @var array{bases: list<string>, replaced: list<HomeImage>} $discarded */
        $discarded = DB::transaction(function () use ($image, $base, $picture, $width, $height, $crop, $exposure): array {
            $image = HomeImage::query()->lockForUpdate()->find($image->id);

            if ($image === null || $image->processing_token !== $this->token) {
                return ['bases' => [$base], 'replaced' => []];
            }

            $previous = $image->path;

            $image->forceFill([
                'original_width' => $width,
                'original_height' => $height,
                'crop' => $crop,
                'path' => $base,
                'width' => $picture->width(),
                'height' => $picture->height(),
                'exposure' => $image->exposure ?? $exposure,
                'status' => CoverStatus::Ready,
                'processing_token' => null,
            ])->save();

            // Una sola foto por bloque: las anteriores se van. Una más nueva
            // que se esté procesando se queda.
            $replaced = $image->section->isSingle()
                ? HomeImage::query()->where('section', $image->section)->where('id', '<', $image->id)->lockForUpdate()->get()->all()
                : [];

            HomeImage::query()->whereKey(array_map(fn (HomeImage $old): int => $old->id, $replaced))->delete();

            return ['bases' => $previous !== null ? [$previous] : [], 'replaced' => array_values($replaced)];
        });

        foreach ($discarded['bases'] as $discardedBase) {
            $disk->delete(HomeImages::variantsOf($discardedBase));
        }

        foreach ($discarded['replaced'] as $old) {
            $disk->delete(HomeImages::filesOf($old));
        }
    }

    /**
     * Agotados los reintentos (por ejemplo, el disco no responde).
     */
    public function failed(?Throwable $exception): void
    {
        $image = $this->image->fresh();

        if ($image !== null && $image->processing_token === $this->token) {
            $this->markFailed($image);
        }
    }

    /**
     * El recorte en píxeles, dentro de la foto.
     *
     * @param  list<float>  $crop
     * @return array{int, int, int, int} [x, y, ancho, alto]
     */
    private function pixels(array $crop, int $width, int $height): array
    {
        $x = min($width - 1, max(0, (int) round($crop[0] * $width)));
        $y = min($height - 1, max(0, (int) round($crop[1] * $height)));

        return [
            $x,
            $y,
            max(1, min($width - $x, (int) round($crop[2] * $width))),
            max(1, min($height - $y, (int) round($crop[3] * $height))),
        ];
    }

    /**
     * La línea de exposición del visor desde el EXIF del original
     * (docs/BRAND.md §8: nunca se inventa). Null si la cámara no la guardó.
     */
    private function exposure(string $bytes): ?string
    {
        $file = tempnam(sys_get_temp_dir(), 'home');

        if ($file === false) {
            return null;
        }

        try {
            file_put_contents($file, $bytes);
            $exif = PhotoExif::read($file);
        } finally {
            @unlink($file);
        }

        $parts = array_filter([
            $exif['aperture'],
            $exif['shutter'],
            $exif['iso'] !== null ? "ISO {$exif['iso']}" : null,
            $exif['focalLength'],
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function markFailed(HomeImage $image): void
    {
        $image->forceFill([
            'status' => CoverStatus::Failed,
            'processing_token' => null,
        ])->save();
    }
}
