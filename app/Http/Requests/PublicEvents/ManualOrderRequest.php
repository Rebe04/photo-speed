<?php

namespace App\Http\Requests\PublicEvents;

use App\Enums\ManualPaymentMethod;
use App\Models\Event;
use App\Models\Order;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registrar una orden manual (PlaceManualOrder): solo el superadmin, con el
 * correo del comprador, cómo le pagó y cuánto recibió. El comprador aceptó
 * los términos al pedirle la compra: el superadmin lo confirma.
 */
class ManualOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('placeManual', Order::class) && $this->user()->can('view', $this->event());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => trim((string) $this->input('email')),
            'reference' => filled($this->input('reference')) ? trim((string) $this->input('reference')) : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'method' => ['required', Rule::enum(ManualPaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1'],
            'terms' => ['accepted'],
            'quote' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms.accepted' => __('Confirm that the buyer accepted the terms.'),
        ];
    }

    public function paymentMethod(): ManualPaymentMethod
    {
        return $this->enum('method', ManualPaymentMethod::class) ?? ManualPaymentMethod::Transfer;
    }

    private function event(): Event
    {
        /** @var Event */
        return $this->route('event');
    }
}
