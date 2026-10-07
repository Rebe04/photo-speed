<?php

namespace App\Http\Requests\Admin;

use App\Models\Sport;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Crear o editar un deporte. El nombre no se repite, sin importar
 * mayúsculas («Fútbol» y «fútbol» son el mismo).
 */
class SportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sport = $this->sport();

        return $sport === null
            ? $this->user()->can('create', Sport::class)
            : $this->user()->can('update', $sport);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) preg_replace('/\s+/', ' ', (string) $this->input('name'))),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail): void {
                $taken = Sport::query()
                    ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                    ->when($this->sport() !== null, fn ($query) => $query->whereKeyNot($this->sport()?->id))
                    ->exists();

                if ($taken) {
                    $fail(__('A sport with that name already exists.'));
                }
            }],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function sport(): ?Sport
    {
        $sport = $this->route('sport');

        return $sport instanceof Sport ? $sport : null;
    }
}
