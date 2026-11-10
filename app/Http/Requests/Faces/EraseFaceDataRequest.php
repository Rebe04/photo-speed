<?php

namespace App\Http\Requests\Faces;

use App\Rules\Turnstile;
use App\Support\Selfie;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * El selfie de «borrar mis datos» (docs/ESPECIFICACION.md §6, tarea 1.11d).
 * Cualquiera lo puede pedir, con cuenta o sin ella. El correo es opcional.
 */
class EraseFaceDataRequest extends FormRequest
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
        // Turnstile (1.22) se revisa aquí, antes de que el controlador llame a Rekognition.
        return [
            'selfie' => Selfie::rules(),
            'email' => ['nullable', 'string', 'email', 'max:255'],
            Turnstile::FIELD => [new Turnstile($this->ip())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['selfie' => __('selfie')];
    }

    public function selfie(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('selfie');
    }

    public function email(): ?string
    {
        $email = $this->validated('email');

        return is_string($email) && $email !== '' ? $email : null;
    }
}
