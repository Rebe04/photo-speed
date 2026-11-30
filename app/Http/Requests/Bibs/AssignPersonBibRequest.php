<?php

namespace App\Http\Requests\Bibs;

use App\Models\Event;
use App\Support\BibNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asignarle un dorsal a una persona (tarea 1.35). Se guarda normalizado,
 * como el dorsal a mano: «005» es «5».
 */
class AssignPersonBibRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Event $event */
        $event = $this->route('event');

        return $this->user()->can('identifyBibs', $event);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'bib_number' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || BibNumber::normalize($value) === null) {
                    $fail(__('Write only the bib number.'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['bib_number' => __('bib')];
    }

    public function bibNumber(): string
    {
        return (string) BibNumber::normalize((string) $this->validated('bib_number'));
    }
}
