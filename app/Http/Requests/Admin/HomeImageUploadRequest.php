<?php

namespace App\Http\Requests\Admin;

use App\Models\HomeImage;
use App\Support\HomeImages;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pedido de URL prefirmada para una foto del inicio (1.24). El tipo y el
 * peso los declara el navegador; el peso se vuelve a comprobar al confirmar.
 */
class HomeImageUploadRequest extends FormRequest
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
            'content_type' => ['required', 'string', Rule::in(array_keys(HomeImages::MIME_TYPES))],
            'size' => ['required', 'integer', 'min:1', 'max:'.HomeImages::MAX_BYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_type.in' => __('The photo must be a JPG, PNG or WebP file.'),
            'size.max' => __('The photo can weigh up to :size MB.', ['size' => HomeImages::MAX_BYTES / 1024 / 1024]),
        ];
    }
}
