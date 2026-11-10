<?php

namespace App\Actions\Home;

use App\Enums\CoverStatus;
use App\Enums\HomeSection;
use App\Jobs\ProcessHomeImage;
use App\Models\HomeImage;
use App\Support\HomeImages;
use App\Support\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * El navegador avisa que terminó de subir una foto del inicio. Se comprueba
 * que el archivo exista y no pese de más, se crea la foto y se encola su
 * procesamiento. En el hero y «Así de rápido» el inicio sigue con la
 * anterior hasta que la nueva quede lista; el crédito (y el pie del hero)
 * pasan de la anterior a la nueva para no escribirlos otra vez.
 */
class ConfirmHomeImageUpload
{
    /**
     * @throws ValidationException si el archivo no está, pesa de más o ya no caben más en «Instantes».
     */
    public function handle(HomeSection $section, string $path): HomeImage
    {
        $disk = Media::disk();

        if (! $disk->exists($path)) {
            throw ValidationException::withMessages([
                'photo' => __('We could not find the uploaded photo. Try again.'),
            ]);
        }

        if ($disk->size($path) > HomeImages::MAX_BYTES) {
            $disk->delete($path);

            throw ValidationException::withMessages([
                'photo' => __('The photo can weigh up to :size MB.', ['size' => HomeImages::MAX_BYTES / 1024 / 1024]),
            ]);
        }

        $image = DB::transaction(function () use ($section, $path, $disk): HomeImage {
            $current = HomeImage::query()->where('section', $section)->lockForUpdate()->orderByDesc('id')->get();

            if (! $section->isSingle() && $current->count() >= HomeImages::MAX_MOMENTS) {
                $disk->delete($path);

                throw ValidationException::withMessages([
                    'photo' => __('Moments can have up to :count photos.', ['count' => HomeImages::MAX_MOMENTS]),
                ]);
            }

            $previous = $current->first();

            $image = new HomeImage;
            $image->forceFill([
                'section' => $section,
                'position' => $section->isSingle() ? 0 : ((int) $current->max('position')) + 1,
                'status' => CoverStatus::Processing,
                'original_path' => $path,
                'processing_token' => Str::random(32),
                'credit_author' => $previous?->credit_author,
                'caption' => $section === HomeSection::Hero ? $previous?->caption : null,
            ])->save();

            return $image;
        });

        ProcessHomeImage::dispatch($image, (string) $image->processing_token);

        return $image;
    }
}
