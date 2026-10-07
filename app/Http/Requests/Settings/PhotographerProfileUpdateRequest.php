<?php

namespace App\Http\Requests\Settings;

use App\Concerns\IdentityValidationRules;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PhotographerProfileUpdateRequest extends FormRequest
{
    use IdentityValidationRules;

    public function authorize(): bool
    {
        return $this->user()->can('edit', PhotographerProfile::class);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdentityForValidation();

        // Acepta «@usuario», «usuario» o el enlace del perfil.
        $instagram = (string) preg_replace('#^(https?://)?(www\.)?instagram\.com/|^@|/$#i', '', trim((string) $this->input('instagram')));

        $this->merge(['instagram' => $instagram === '' ? null : $instagram]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'display_name' => ['required', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:500'],
            'instagram' => ['nullable', 'string', 'regex:/^[A-Za-z0-9._]{1,30}$/'],
            'city' => ['required', 'string', 'max:100'],
            ...$this->identityRules($user),
        ];
    }

    /**
     * @return array{display_name: string, bio: string|null, instagram: string|null, city: string}
     */
    public function profileData(): array
    {
        return [
            'display_name' => $this->string('display_name')->toString(),
            'bio' => $this->filled('bio') ? $this->string('bio')->toString() : null,
            'instagram' => $this->filled('instagram') ? $this->string('instagram')->toString() : null,
            'city' => $this->string('city')->toString(),
        ];
    }
}
