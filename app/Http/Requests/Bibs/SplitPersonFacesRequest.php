<?php

namespace App\Http\Requests\Bibs;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Las caras que se separan de una persona (tarea 1.37). Que sean de esa
 * persona lo revisa SplitPersonFaces, con el evento bloqueado.
 */
class SplitPersonFacesRequest extends FormRequest
{
    /** Las de una página de «Caras de la persona» (GetPersonFaces::PER_PAGE) alcanzan de sobra. */
    public const int MAX_FACES = 200;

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
            'faces' => ['required', 'array', 'min:1', 'max:'.self::MAX_FACES],
            'faces.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['faces.required' => __('Choose the faces that are not of this person.')];
    }

    /**
     * @return list<int>
     */
    public function faceIds(): array
    {
        /** @var list<int|string> $faces */
        $faces = $this->validated('faces');

        return array_map(intval(...), $faces);
    }
}
