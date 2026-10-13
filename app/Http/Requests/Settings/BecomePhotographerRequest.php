<?php

namespace App\Http\Requests\Settings;

use App\Models\PhotographerProfile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BecomePhotographerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('become', PhotographerProfile::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms.accepted' => __('Accept the terms for photographers to continue.'),
        ];
    }
}
