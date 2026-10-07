<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos del evento, al crearlo y al editarlo. Se aceptan fechas pasadas:
 * el formulario solo avisa (docs/ESPECIFICACION.md §4.1).
 */
class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->event();

        return $event === null
            ? $this->user()->can('create', Event::class)
            : $this->user()->can('update', $event);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'cover_credit' => $this->filled('cover_credit') ? trim((string) $this->input('cover_credit')) : null,
            'has_minors' => $this->boolean('has_minors'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $currentSportId = $this->event()?->sport_id;

        return [
            'name' => ['required', 'string', 'max:120'],
            // Un deporte desactivado no se ofrece, pero el evento que ya lo
            // usa puede conservarlo.
            'sport_id' => ['required', 'integer', Rule::exists('sports', 'id')->where(
                fn (Builder $query) => $query->where('is_active', true)
                    ->when($currentSportId !== null, fn (Builder $query) => $query->orWhere('id', $currentSportId)),
            )],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'city' => ['required', 'string', 'max:80'],
            'venue' => ['required', 'string', 'max:120'],
            'cover_credit' => ['nullable', 'string', 'max:80'],
            'has_minors' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, sport_id: int, event_date: string, city: string, venue: string, cover_credit: string|null, has_minors: bool}
     */
    public function eventData(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'sport_id' => $this->integer('sport_id'),
            'event_date' => $this->string('event_date')->toString(),
            'city' => $this->string('city')->trim()->toString(),
            'venue' => $this->string('venue')->trim()->toString(),
            'cover_credit' => $this->filled('cover_credit') ? $this->string('cover_credit')->toString() : null,
            'has_minors' => $this->boolean('has_minors'),
        ];
    }

    private function event(): ?Event
    {
        $event = $this->route('event');

        return $event instanceof Event ? $event : null;
    }
}
