<?php

namespace App\Http\Requests\PublicEvents;

use App\Models\Event;
use App\Support\Selfie;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Búsqueda por selfie en la página pública del evento (1.12b, §6), con
 * cuenta o sin ella.
 */
class SearchSelfieRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->event());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['selfie' => Selfie::rules()];
    }

    /**
     * Sin caras no hay dónde buscar: el evento ya borró sus datos faciales (§6).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->event()->facesDeleted()) {
                $validator->errors()->add('selfie', __('The selfie search is no longer available for this event.'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['selfie' => __('selfie')];
    }

    public function selfie(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('selfie');
    }

    public function event(): Event
    {
        /** @var Event */
        return $this->route('event');
    }
}
