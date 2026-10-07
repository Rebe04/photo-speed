<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Support\EventCover;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmación de la subida de la portada. Solo se acepta una ruta de este
 * evento con la forma que genera CreateCoverUpload.
 */
class ConfirmCoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->event());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! EventCover::isUploadPathFor($this->event(), $value)) {
                    $fail(__('We could not find the uploaded cover. Try again.'));
                }
            }],
        ];
    }

    public function event(): Event
    {
        /** @var Event $event */
        $event = $this->route('event');

        return $event;
    }
}
