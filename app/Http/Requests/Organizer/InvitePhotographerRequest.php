<?php

namespace App\Http\Requests\Organizer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Invitar a un fotógrafo verificado por su correo (InvitePhotographer).
 */
class InvitePhotographerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('invitePhotographers', $this->route('event'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => trim((string) $this->input('email'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
        ];
    }
}
