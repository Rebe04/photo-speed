<?php

namespace App\Http\Requests\Admin;

use App\Models\Event;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Cancelar un evento publicado (tarea 1.41): con el motivo y el nombre del
 * evento escrito otra vez, para no cancelar el que no es.
 */
class CancelEventRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('cancel', $this->event());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'confirmation' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || mb_strtolower(trim($value)) !== mb_strtolower(trim($this->event()->name))) {
                    $fail(__('Type the name of the event exactly as it appears.'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => __('reason'),
            'confirmation' => __('event name'),
        ];
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    public function event(): Event
    {
        /** @var Event $event */
        $event = $this->route('event');

        return $event;
    }
}
