<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PasswordUpdateRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Quien no tiene contraseña (cuentas del checkout, 1.16) la crea sin la actual.
            'current_password' => $this->user()?->password === null ? ['prohibited'] : $this->currentPasswordRules(),
            'password' => $this->passwordRules(),
        ];
    }
}
