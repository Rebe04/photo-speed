<?php

namespace App\Http\Requests\Admin;

use App\Models\Photo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ocultar una foto por un reclamo (tarea 1.19b): el motivo queda guardado,
 * por ejemplo, quién reclamó y cuándo.
 */
class HidePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('hide', Photo::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => __('reason'),
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }
}
