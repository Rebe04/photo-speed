<?php

namespace App\Http\Requests\Admin;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Activar o quitar el modo patrocinado de un evento (SetEventSponsored):
 * solo el superadmin.
 */
class SetEventSponsoredRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sponsor', Event::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sponsored' => ['required', 'boolean'],
        ];
    }
}
