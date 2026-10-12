<?php

namespace App\Http\Requests\Packages;

use App\Models\Entitlement;
use App\Support\Selfie;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * El selfie del comprador de un paquete sin fotos (§3.3, 1.15b): se busca
 * en el evento del paquete, como en la página del evento (1.12b).
 */
class PackageSelfieRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->entitlement());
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
            if ($this->entitlement()->event->facesDeleted()) {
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

    public function entitlement(): Entitlement
    {
        /** @var Entitlement */
        return $this->route('entitlement');
    }
}
