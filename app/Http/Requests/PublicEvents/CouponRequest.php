<?php

namespace App\Http\Requests\PublicEvents;

use App\Models\Event;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * «¿Tienes un código?» en el resumen de pago (§3.5, 1.27). Si sirve lo
 * decide ValidateCoupon.
 */
class CouponRequest extends FormRequest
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
        return [
            'coupon' => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'coupon.required' => __('Write your code.'),
        ];
    }

    public function code(): string
    {
        return $this->string('coupon')->toString();
    }

    private function event(): Event
    {
        /** @var Event */
        return $this->route('event');
    }
}
