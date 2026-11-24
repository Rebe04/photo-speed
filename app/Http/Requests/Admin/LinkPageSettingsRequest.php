<?php

namespace App\Http\Requests\Admin;

use App\Models\LinkPageLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * La configuración de la página de enlaces (tarea 1.31), solo el
 * superadmin: cuántos eventos muestra y su texto corto.
 */
class LinkPageSettingsRequest extends FormRequest
{
    public const int MAX_EVENTS = 3;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', LinkPageLink::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $tagline = trim((string) preg_replace('/\s+/', ' ', (string) $this->input('tagline')));

        $this->merge(['tagline' => $tagline === '' ? null : $tagline]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'event_count' => ['required', 'integer', 'min:0', 'max:'.self::MAX_EVENTS],
            'tagline' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'event_count' => __('events to show'),
            'tagline' => __('short text'),
        ];
    }
}
