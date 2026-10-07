<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Support\EventCover;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pedido de URL prefirmada para la portada. El tipo y el peso los declara
 * el navegador; el peso se vuelve a comprobar al confirmar la subida.
 */
class CoverUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event && $this->user()->can('update', $event);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content_type' => ['required', 'string', Rule::in(array_keys(EventCover::MIME_TYPES))],
            'size' => ['required', 'integer', 'min:1', 'max:'.EventCover::MAX_BYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_type.in' => __('The cover must be a JPG, PNG or WebP photo.'),
            'size.max' => __('The cover can weigh up to :size MB.', ['size' => EventCover::MAX_BYTES / 1024 / 1024]),
        ];
    }
}
