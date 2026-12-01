<?php

namespace App\Http\Requests\Bibs;

use App\Actions\Bibs\GetBibPeople;
use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Las personas que se unen en una (tarea 1.37), elegidas en «Personas del
 * dorsal». Que sean del evento lo revisa MergePeople.
 */
class MergePeopleRequest extends FormRequest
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
            'people' => ['required', 'array', 'min:2', 'max:'.GetBibPeople::MAX_PEOPLE],
            'people.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'people.required' => __('Choose at least two people of this event.'),
            'people.min' => __('Choose at least two people of this event.'),
        ];
    }

    /**
     * @return list<int>
     */
    public function personIds(): array
    {
        /** @var list<int|string> $people */
        $people = $this->validated('people');

        return array_map(intval(...), $people);
    }
}
