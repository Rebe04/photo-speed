<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Datos del evento, al crearlo y al editarlo. La fecha es de mañana en
 * adelante: las inscripciones de fotógrafos cierran a más tardar el día
 * antes (docs/ESPECIFICACION.md §4.1). Un evento que ya pasó conserva su
 * fecha mientras no la cambien.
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
            'uses_bibs' => $this->boolean('uses_bibs'),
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
            'event_date' => ['required', 'date_format:Y-m-d', ...$this->eventDateRules()],
            // Hora de Colombia. De ella depende el cierre por defecto de la preventa.
            'start_time' => ['required', 'date_format:H:i'],
            'city' => ['required', 'string', 'max:80'],
            'venue' => ['required', 'string', 'max:120'],
            'cover_credit' => ['nullable', 'string', 'max:80'],
            'has_minors' => ['boolean'],
            // Se puede cambiar en cualquier momento: la lectura de dorsales
            // sigue el valor al procesar cada foto (1.23).
            'uses_bibs' => ['boolean'],
        ];
    }

    /**
     * @return array{name: string, sport_id: int, event_date: string, start_time: string, city: string, venue: string, cover_credit: string|null, has_minors: bool, uses_bibs: bool}
     */
    public function eventData(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'sport_id' => $this->integer('sport_id'),
            'event_date' => $this->string('event_date')->toString(),
            'start_time' => $this->string('start_time')->toString(),
            'city' => $this->string('city')->trim()->toString(),
            'venue' => $this->string('venue')->trim()->toString(),
            'cover_credit' => $this->filled('cover_credit') ? $this->string('cover_credit')->toString() : null,
            'has_minors' => $this->boolean('has_minors'),
            'uses_bibs' => $this->boolean('uses_bibs'),
        ];
    }

    /**
     * @return list<string>
     */
    private function eventDateRules(): array
    {
        if (! $this->changesEventDate()) {
            return [];
        }

        $deadline = $this->enrollmentDeadline();

        // El superadmin crea eventos de hoy: no reciben inscripciones, pero
        // él invita a los fotógrafos (InvitePhotographer).
        $fromDate = $this->user()->isSuperAdmin() ? 'after_or_equal:today' : 'after:today';

        // Las inscripciones tienen que cerrar antes del día del evento.
        return $deadline === null ? [$fromDate] : [$fromDate, 'after:'.$deadline];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $deadline = $this->enrollmentDeadline();

        return [
            'event_date.after' => $deadline !== null && $this->string('event_date')->toString() > today()->toDateString()
                ? __('The event must be after the enrollment deadline (:date). Change it in the rules first.', [
                    'date' => CarbonImmutable::parse($deadline)->format('d/m/Y'),
                ])
                : __('The event date must be from tomorrow on.'),
            'event_date.after_or_equal' => __('The event date must be from today on.'),
        ];
    }

    private function changesEventDate(): bool
    {
        return $this->event()?->event_date->toDateString() !== $this->input('event_date');
    }

    /**
     * Cierre de inscripciones que fijó el organizador, como AAAA-MM-DD.
     */
    private function enrollmentDeadline(): ?string
    {
        return $this->event()?->rules?->enrollment_deadline?->toDateString();
    }

    private function event(): ?Event
    {
        $event = $this->route('event');

        return $event instanceof Event ? $event : null;
    }
}
