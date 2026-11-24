<?php

namespace App\Http\Requests\Admin;

use App\Enums\LinkIcon;
use App\Models\LinkPageLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

/**
 * Crear o cambiar un enlace de la página de enlaces (tarea 1.31), solo el
 * superadmin. La URL va solo con https://.
 */
class LinkPageLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $link = $this->route('linkPageLink');

        return $link instanceof LinkPageLink
            ? $this->user()?->can('update', $link) ?? false
            : $this->user()?->can('create', LinkPageLink::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) preg_replace('/\s+/', ' ', (string) $this->input('title'))),
            'url' => trim((string) $this->input('url')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:2048', 'url:https'],
            'icon' => ['required', new Enum(LinkIcon::class)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => __('title'),
            'url' => __('link'),
            'icon' => __('icon'),
        ];
    }

    /**
     * @return array{title: string, url: string, icon: string, is_active: bool}
     */
    public function link(): array
    {
        return [
            'title' => (string) $this->validated('title'),
            'url' => (string) $this->validated('url'),
            'icon' => (string) $this->validated('icon'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
