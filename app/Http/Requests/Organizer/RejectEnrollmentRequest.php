<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        /** @var Event $event */
        $event = $this->route('event');

        return [
            // Después del cierre solo retira el superadmin, y el motivo queda
            // de registro (RejectEnrollment).
            'reason' => [Rule::requiredIf(fn (): bool => ! $event->isOpenForEnrollment() && $this->user()->isSuperAdmin()), 'nullable', 'string', 'max:500'],
        ];
    }
}
