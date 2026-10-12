<?php

namespace App\Http\Requests\Settings;

use App\Concerns\IdentityValidationRules;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Rules\Nit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrganizerProfileUpdateRequest extends FormRequest
{
    use IdentityValidationRules;

    public function authorize(): bool
    {
        return $this->user()->can('edit', OrganizerProfile::class);
    }

    protected function prepareForValidation(): void
    {
        $this->prepareIdentityForValidation();

        $nit = (string) preg_replace('/[\s.]/', '', (string) $this->input('nit'));

        $this->merge(['nit' => $nit === '' ? null : $nit]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $approved = (bool) $user->organizerProfile?->isApproved();

        return [
            'organization_name' => ['required', 'string', 'max:120'],
            // Después de aprobado, el NIT queda fijo (SubmitOrganizerProfile).
            'nit' => [Rule::excludeIf($approved), 'nullable', 'string', new Nit],
            // Los términos para organizadores se aceptan al pedir el rol (1.19).
            'terms' => $approved ? ['exclude'] : ['accepted'],
            ...$this->identityRules($user),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms.accepted' => __('Accept the terms for organizers to send your request.'),
        ];
    }

    /**
     * @return array{organization_name: string, nit: string|null}
     */
    public function profileData(): array
    {
        return [
            'organization_name' => $this->string('organization_name')->toString(),
            'nit' => $this->filled('nit') ? $this->string('nit')->toString() : null,
        ];
    }
}
