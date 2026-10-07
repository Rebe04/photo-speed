<?php

namespace App\Http\Requests\Organizer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Rechazar una solicitud o retirar a un fotógrafo aprobado. El motivo es
 * opcional y le llega al fotógrafo por correo.
 */
class RejectEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('review', $this->route('enrollment'));
    }

    protected function prepareForValidation(): void
    {
        $reason = trim((string) $this->input('reason'));

        $this->merge(['reason' => $reason === '' ? null : $reason]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
