<?php

namespace App\Http\Requests\PublicEvents;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * «¿Cuál eres tú?» en los resultados por dorsal (1.36): el dorsal y la cara
 * que eligió. Que la cara sea una de las del dorsal lo revisa GetBibFaces.
 */
class ChooseBibFaceRequest extends SearchBibRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'face' => ['required', 'integer', 'min:1'],
        ];
    }

    public function faceId(): int
    {
        return (int) $this->validated('face');
    }
}
