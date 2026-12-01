<?php

namespace App\Http\Requests\Photographer;

use App\Models\Event;
use App\Support\EventPhoto;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Confirmación de la subida de una foto. Solo se acepta una ruta de este
 * evento y de este fotógrafo con la forma que genera CreatePhotoUploads.
 */
class ConfirmPhotoRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('uploadPhotos', $this->event());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! EventPhoto::isOriginalPathFor($this->event()->id, $this->photographerId(), $value)) {
                    $fail(__('We could not find the uploaded photo. Try again.'));
                }
            }],
            'name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * El dueño de las fotos: quien sube.
     */
    protected function photographerId(): int
    {
        return (int) $this->user()?->id;
    }

    public function event(): Event
    {
        $event = $this->route('event');

        abort_unless($event instanceof Event, 404);

        return $event;
    }
}
