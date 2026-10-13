<?php

namespace App\Http\Requests\Admin;

use App\Models\Payout;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * La transferencia de una liquidación ya hecha (tarea 1.18): su referencia
 * y el día en que se hizo, entre el día en que se preparó y hoy.
 */
class PayPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->payout());
    }

    public function payout(): Payout
    {
        /** @var Payout */
        return $this->route('payout');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:100'],
            // No antes de prepararla: el monto y la cuenta salen del borrador.
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$this->payout()->created_at?->toDateString()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reference' => __('reference'),
            'paid_on' => __('payment date'),
        ];
    }

    public function reference(): string
    {
        return trim($this->string('reference')->toString());
    }

    /**
     * Hoy, a esta hora; un día anterior, a mediodía de Colombia.
     */
    public function paidAt(): CarbonImmutable
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', $this->string('paid_on')->toString())->startOfDay();

        return $day->isToday() ? CarbonImmutable::now() : $day->setTime(12, 0);
    }
}
