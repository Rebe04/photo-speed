<?php

namespace App\Http\Requests\Photographer;

use App\Models\Event;
use App\Support\EventPhoto;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Pedido de URLs prefirmadas para un lote de fotos. El tipo y el peso los
 * declara el navegador; el peso se vuelve a comprobar al confirmar.
 */
class PhotoUploadsRequest extends FormRequest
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
            'files' => ['required', 'array', 'min:1', 'max:'.EventPhoto::BATCH_SIZE],
            'files.*' => ['required', 'array:name,content_type,size'],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.content_type' => ['required', 'string', Rule::in(array_keys(EventPhoto::MIME_TYPES))],
            'files.*.size' => ['required', 'integer', 'min:1', 'max:'.EventPhoto::MAX_BYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'files.max' => __('Upload up to :count photos at a time.', ['count' => EventPhoto::BATCH_SIZE]),
            'files.*.content_type.in' => __('Only JPG photos can be uploaded.'),
            'files.*.size.max' => __('Each photo can weigh up to :size MB.', ['size' => EventPhoto::MAX_BYTES / 1024 / 1024]),
        ];
    }

    /**
     * @return list<array{name: string, content_type: string, size: int}>
     */
    public function photoFiles(): array
    {
        /** @var list<array{name: string, content_type: string, size: int|string}> $files */
        $files = $this->validated('files');

        return array_map(fn (array $file): array => [
            'name' => $file['name'],
            'content_type' => $file['content_type'],
            'size' => (int) $file['size'],
        ], $files);
    }

    public function event(): Event
    {
        $event = $this->route('event');

        abort_unless($event instanceof Event, 404);

        return $event;
    }
}
