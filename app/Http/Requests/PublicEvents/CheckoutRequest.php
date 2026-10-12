<?php

namespace App\Http\Requests\PublicEvents;

use App\Models\Event;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Confirmar la orden (1.13). Sin sesión se compra con el correo, y crear la
 * cuenta exige aceptar los términos (§2.1). El resumen que vio el comprador
 * vuelve con la confirmación (PricedCart::quote()).
 */
class CheckoutRequest extends FormRequest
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
        $guest = $this->user() === null;

        return [
            'email' => $guest ? ['required', 'string', 'email', 'max:255'] : ['exclude'],
            'terms' => $guest ? ['accepted'] : ['exclude'],
            'quote' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms.accepted' => __('Accept the terms to continue.'),
        ];
    }

    public function email(): ?string
    {
        return $this->user() === null ? $this->string('email')->trim()->toString() : null;
    }

    public function quote(): string
    {
        return $this->string('quote')->toString();
    }

    private function event(): Event
    {
        /** @var Event */
        return $this->route('event');
    }
}
