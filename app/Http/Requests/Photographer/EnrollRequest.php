<?php

namespace App\Http\Requests\Photographer;

use App\Models\Event;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Inscripción a un evento. Que acepte las instrucciones, cuando las hay, lo
 * exige EnrollPhotographer.
 */
class EnrollRequest extends FormRequest
{
    public function authorize(): Response
    {
        $event = $this->route('event');

        abort_unless($event instanceof Event, 404);

        return Gate::inspect('enroll', $event);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'accept_guidelines' => ['boolean'],
        ];
    }
}
