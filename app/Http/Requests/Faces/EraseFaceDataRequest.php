<?php

namespace App\Http\Requests\Faces;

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
        return [
            'selfie' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.Selfie::MAX_KB],
            'email' => ['nullable', 'string', 'email', 'max:255'],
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
