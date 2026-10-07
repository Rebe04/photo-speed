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

        return [
            'organization_name' => ['required', 'string', 'max:120'],
            // Después de aprobado, el NIT queda fijo (SubmitOrganizerProfile).
            'nit' => [Rule::excludeIf((bool) $user->organizerProfile?->isApproved()), 'nullable', 'string', new Nit],
            ...$this->identityRules($user),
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
