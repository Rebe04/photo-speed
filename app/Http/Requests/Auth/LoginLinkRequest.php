<?php

namespace App\Http\Requests\Auth;

use App\Rules\Turnstile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * El correo al que se pide el enlace para entrar sin contraseña (1.16).
 */
class LoginLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            Turnstile::FIELD => [new Turnstile($this->ip())],
        ];
    }
}
