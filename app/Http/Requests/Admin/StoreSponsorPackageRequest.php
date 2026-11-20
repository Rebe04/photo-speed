<?php

namespace App\Http\Requests\Admin;

use App\Enums\ManualPaymentMethod;
use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registrar un paquete prepagado de fotos (RegisterSponsorPackage): solo el
 * superadmin, con las fotos, el monto que pagó el organizador, cómo lo pagó
 * y la referencia.
 */
class StoreSponsorPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('sponsor', Event::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference' => filled($this->input('reference')) ? trim((string) $this->input('reference')) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'integer', 'min:1', 'max:1000000'],
            'amount' => ['required', 'integer', 'min:0', 'max:2000000000'],
            'method' => ['required', Rule::enum(ManualPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function paymentMethod(): ManualPaymentMethod
    {
        return $this->enum('method', ManualPaymentMethod::class) ?? ManualPaymentMethod::Transfer;
    }
}
