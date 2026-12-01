<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Organizer\EventRulesRequest;
use App\Models\PlatformSetting;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Comisiones globales, en puntos básicos. Juntas tienen que dejar algo
 * para los fotógrafos. La comisión mínima, en pesos, define el precio
 * mínimo de los eventos (§3.1). Los días de retención cubren devoluciones y
 * contracargos (§3.4).
 */
class PlatformSettingsRequest extends FormRequest
{
    /** Un contracargo con tarjeta puede llegar meses después; más que esto no tiene sentido retener. */
    public const int MAX_HOLD_DAYS = 120;

    /** El costo de transferencia de una liquidación no pasa del 5% (1.39)... */
    public const int MAX_TRANSFER_FEE_BPS = 500;

    /** ...ni de $20.000. */
    public const int MAX_TRANSFER_FEE_CAP = 20000;

    public function authorize(): bool
    {
        return $this->user()->can('update', PlatformSetting::current());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'platform_fee_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'max_organizer_fee_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'min_photo_fee' => ['required', 'integer', 'min:0', 'max:1000000'],
            'min_package_fee' => ['required', 'integer', 'min:0', 'max:1000000'],
            'balance_hold_days' => ['required', 'integer', 'min:0', 'max:'.self::MAX_HOLD_DAYS],
            // El costo de transferencia (1.39): razonable, nunca una comisión más.
            'transfer_fee_bps' => ['required', 'integer', 'min:0', 'max:'.self::MAX_TRANSFER_FEE_BPS],
            'transfer_fee_cap' => ['required', 'integer', 'min:0', 'max:'.self::MAX_TRANSFER_FEE_CAP],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'min_photo_fee' => __('minimum fee per photo'),
            'min_package_fee' => __('minimum fee per package'),
            'balance_hold_days' => __('hold days'),
            'transfer_fee_bps' => __('transfer cost'),
            'transfer_fee_cap' => __('transfer cost cap'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->integer('platform_fee_bps') + $this->integer('max_organizer_fee_bps') >= 10000) {
                    $validator->errors()->add('max_organizer_fee_bps', __('Together, the fees must leave something for the photographers.'));
                }

                // El precio mínimo que resulta tiene que caber en los precios permitidos.
                foreach (['min_photo_fee', 'min_package_fee'] as $field) {
                    if (PlatformSetting::minimumPrice($this->integer($field), $this->integer('platform_fee_bps')) > EventRulesRequest::MAX_PRICE) {
                        $validator->errors()->add($field, __('With this minimum, prices would have to be over :max.', ['max' => Money::format(EventRulesRequest::MAX_PRICE)]));
                    }
                }
            },
        ];
    }

    /**
     * @return array{platform_fee_bps: int, max_organizer_fee_bps: int, min_photo_fee: int, min_package_fee: int, balance_hold_days: int, transfer_fee_bps: int, transfer_fee_cap: int}
     */
    public function settings(): array
    {
        return [
            'platform_fee_bps' => $this->integer('platform_fee_bps'),
            'max_organizer_fee_bps' => $this->integer('max_organizer_fee_bps'),
            'min_photo_fee' => $this->integer('min_photo_fee'),
            'min_package_fee' => $this->integer('min_package_fee'),
            'balance_hold_days' => $this->integer('balance_hold_days'),
            'transfer_fee_bps' => $this->integer('transfer_fee_bps'),
            'transfer_fee_cap' => $this->integer('transfer_fee_cap'),
        ];
    }
}
