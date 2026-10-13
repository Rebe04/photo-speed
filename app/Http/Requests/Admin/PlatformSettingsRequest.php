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
     * @return array{platform_fee_bps: int, max_organizer_fee_bps: int, min_photo_fee: int, min_package_fee: int, balance_hold_days: int}
     */
    public function settings(): array
    {
        return [
            'platform_fee_bps' => $this->integer('platform_fee_bps'),
            'max_organizer_fee_bps' => $this->integer('max_organizer_fee_bps'),
            'min_photo_fee' => $this->integer('min_photo_fee'),
            'min_package_fee' => $this->integer('min_package_fee'),
            'balance_hold_days' => $this->integer('balance_hold_days'),
        ];
    }
}
