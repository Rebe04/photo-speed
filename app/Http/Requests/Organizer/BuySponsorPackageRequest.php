<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Comprar un paquete de fotos para el evento patrocinado (BuySponsorPackage):
 * cuántas fotos, el precio que vio, cómo paga y, por transferencia, el
 * comprobante ya subido. Acepta que las fotos que no se usen se pierden.
 */
class BuySponsorPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event && $this->user()->can('buySponsorPackages', $event);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'integer', 'min:1'],
            'quote' => ['required', 'string', 'max:64'],
            'method' => ['required', Rule::in(['online', 'transfer'])],
            'receipt_path' => ['required_if:method,transfer', 'nullable', 'string', 'max:255'],
            'terms' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms.accepted' => __('Accept that the photos you do not use are not refunded.'),
            'receipt_path.required_if' => __('Upload the receipt of the transfer.'),
        ];
    }
}
