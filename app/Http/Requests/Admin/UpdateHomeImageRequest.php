<?php

namespace App\Http\Requests\Admin;

use App\Enums\HomeSection;
use App\Models\HomeImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Textos de una foto del inicio (1.24). La descripción y el autor son
 * obligatorios (docs/BRAND.md §8); el resto depende del bloque.
 */
class UpdateHomeImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->homeImage());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'alt' => ['required', 'string', 'max:200'],
            'credit_author' => ['required', 'string', 'max:80'],
        ];

        return [...$rules, ...match ($this->homeImage()->section) {
            HomeSection::Hero => [
                'caption' => ['nullable', 'string', 'max:120'],
                'exposure' => ['nullable', 'string', 'max:80'],
            ],
            HomeSection::How => [
                // Sin dorsal (un festival), la foto se encontró con un selfie.
                'bib' => ['nullable', 'string', 'regex:/^\d{1,10}$/'],
                'bib_box' => ['nullable', 'array', 'list', 'size:4'],
                'bib_box.*' => ['required', 'numeric', 'between:0,1'],
            ],
            HomeSection::Moment => [
                'sport' => ['nullable', 'string', 'max:40'],
            ],
        }];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $box = $this->input('bib_box');

            if ($validator->errors()->isNotEmpty() || ! is_array($box) || count($box) !== 4) {
                return;
            }

            [$x, $y, $width, $height] = array_map('floatval', array_values($box));

            if ($width <= 0 || $height <= 0 || $x + $width > 1.0001 || $y + $height > 1.0001) {
                $validator->errors()->add('bib_box', __('The bib box must fit inside the photo.'));
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'alt' => __('description'),
            'credit_author' => __('author'),
            'bib' => __('bib'),
        ];
    }

    /**
     * Lo validado, con los textos vacíos como null y el recuadro en números.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = array_map(
            fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value,
            $this->validated(),
        );

        if (array_key_exists('bib_box', $values) && is_array($values['bib_box'])) {
            $values['bib_box'] = array_map(fn (mixed $value): float => round((float) $value, 4), array_values($values['bib_box']));
        }

        return $values;
    }

    public function homeImage(): HomeImage
    {
        /** @var HomeImage $image */
        $image = $this->route('homeImage');

        return $image;
    }
}
