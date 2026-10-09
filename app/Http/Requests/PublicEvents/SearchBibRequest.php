<?php

namespace App\Http\Requests\PublicEvents;

use App\Models\Event;
use App\Support\BibNumber;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Búsqueda por dorsal en la página pública del evento (1.12). El dorsal se
 * busca normalizado, como lo guardan el OCR y la identificación a mano:
 * «0612» es «612».
 */
class SearchBibRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->event());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'dorsal' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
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
        return ['dorsal' => __('bib')];
    }

    public function bibNumber(): string
    {
        return (string) BibNumber::normalize((string) $this->validated('dorsal'));
    }

    /**
     * Un dorsal inválido vuelve a la página del evento, donde está el buscador.
     */
    protected function getRedirectUrl(): string
    {
        return route('events.show', $this->event());
    }

    private function event(): Event
    {
        /** @var Event */
        return $this->route('event');
    }
}
