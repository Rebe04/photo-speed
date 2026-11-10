<?php

namespace App\Http\Requests\Admin;

use App\Models\HomeImage;
use App\Support\HomeImages;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Recorte de una foto del hero o de «Así de rápido» (1.24), en fracciones
 * del original: [izquierda, arriba, ancho, alto]. Tiene que caber en la foto,
 * tener la proporción del bloque y no quedar muy pequeño.
 */
class CropHomeImageRequest extends FormRequest
{
    private const float EDGE = 0.0001;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->homeImage());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'crop' => ['required', 'array', 'list', 'size:4'],
            'crop.*' => ['required', 'numeric', 'between:0,1'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $image = $this->homeImage();
            $aspect = $image->section->aspect();

            if ($aspect === null || $image->original_width === null || $image->original_height === null) {
                $validator->errors()->add('crop', __('This photo cannot be cropped.'));

                return;
            }

            [$x, $y, $width, $height] = $this->crop();

            if ($width <= 0 || $height <= 0 || $x + $width > 1 + self::EDGE || $y + $height > 1 + self::EDGE) {
                $validator->errors()->add('crop', __('The crop must fit inside the photo.'));

                return;
            }

            $pixelsWide = $width * $image->original_width;
            $ratio = $pixelsWide / ($height * $image->original_height);

            if (abs($ratio - $aspect) / $aspect > HomeImages::ASPECT_TOLERANCE) {
                $validator->errors()->add('crop', __('The crop must keep the proportion of its section.'));

                return;
            }

            if ($pixelsWide < HomeImages::MIN_CROPPED_WIDTH) {
                $validator->errors()->add('crop', __('The crop is too small: it must be at least :width px wide.', ['width' => HomeImages::MIN_CROPPED_WIDTH]));
            }
        }];
    }

    public function homeImage(): HomeImage
    {
        /** @var HomeImage $image */
        $image = $this->route('homeImage');

        return $image;
    }

    /**
     * @return list<float>
     */
    public function crop(): array
    {
        /** @var list<int|float|string> $crop */
        $crop = $this->input('crop');

        return array_map(fn (int|float|string $value): float => round((float) $value, 6), $crop);
    }
}
