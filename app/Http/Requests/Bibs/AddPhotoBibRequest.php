<?php

namespace App\Http\Requests\Bibs;

use App\Models\Event;
use App\Models\Photo;
use App\Support\BibNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Poner un dorsal a mano o corregir una lectura (`replaces`). Se guarda
 * normalizado, como lo lee el OCR y lo busca el competidor: «#0042» es «42».
 */
class AddPhotoBibRequest extends FormRequest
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
        /** @var Photo $photo */
        $photo = $this->route('photo');

        return [
            'bib_number' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || BibNumber::normalize($value) === null) {
                    $fail(__('Write only the bib number.'));
                }
            }],
            'replaces' => ['nullable', 'integer', Rule::exists('bib_detections', 'id')->where('photo_id', $photo->id)],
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
