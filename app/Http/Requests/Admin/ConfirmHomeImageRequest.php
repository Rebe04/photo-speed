<?php

namespace App\Http\Requests\Admin;

use App\Enums\HomeSection;
use App\Models\HomeImage;
use App\Support\HomeImages;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Confirmación de la subida de una foto del inicio (1.24). Solo se acepta
 * una ruta con la forma que genera CreateHomeImageUpload y que ninguna
 * foto use ya.
 */
class ConfirmHomeImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', HomeImage::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'section' => ['required', Rule::enum(HomeSection::class)],
            'path' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! HomeImages::isOriginalPath($value)) {
                        $fail(__('We could not find the uploaded photo. Try again.'));
                    }
                },
                Rule::unique('home_images', 'original_path'),
            ],
        ];
    }

    public function section(): HomeSection
    {
        return HomeSection::from($this->string('section')->toString());
    }
}
