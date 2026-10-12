<?php

namespace App\Http\Requests\Packages;

use App\Actions\Packages\ChoosePackagePhotos;
use App\Models\Entitlement;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Las fotos sin identificar que elige el comprador de un paquete sin fotos
 * (§3.3, 1.15b): de 1 a 20. Que estén sin identificar y sean del evento lo
 * comprueba ChoosePackagePhotos, con el paquete bloqueado.
 */
class ChoosePackagePhotosRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Entitlement $entitlement */
        $entitlement = $this->route('entitlement');

        return Gate::inspect('manage', $entitlement);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.ChoosePackagePhotos::MAX_PHOTOS],
            'photos.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photos.required' => __('Choose at least one photo.'),
            'photos.min' => __('Choose at least one photo.'),
            'photos.max' => __('You can choose up to :max photos.', ['max' => ChoosePackagePhotos::MAX_PHOTOS]),
        ];
    }

    /**
     * @return list<int>
     */
    public function photoIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('photos')));
    }
}
