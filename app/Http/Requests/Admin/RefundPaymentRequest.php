<?php

namespace App\Http\Requests\Admin;

use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * La devolución de un pago sobrante ya hecha (tarea 1.18b): su referencia
 * y el día en que se hizo, entre el día en que se cobró y hoy.
 */
class RefundPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('refund', $this->payment());
    }

    public function payment(): Payment
    {
        /** @var Payment */
        return $this->route('payment');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $since = $this->payment()->refund_due_at ?? $this->payment()->created_at;

        return [
            'reference' => ['required', 'string', 'max:100'],
            'refunded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$since?->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reference' => __('reference'),
            'refunded_on' => __('refund date'),
        ];
    }

    public function reference(): string
    {
        return trim($this->string('reference')->toString());
    }

    /**
     * Hoy, a esta hora; un día anterior, a mediodía de Colombia, pero nunca
     * antes del cobro.
     */
    public function refundedAt(): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', $this->string('refunded_on')->toString())->startOfDay();
        $at = $day->isToday() ? CarbonImmutable::now() : $day->setTime(12, 0);
        $due = $this->payment()->refund_due_at;

        return $due !== null && $at->lessThan($due) ? $due : $at;
    }
}
