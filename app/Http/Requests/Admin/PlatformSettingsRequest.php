<?php

namespace App\Http\Requests\Admin;

use App\Models\PlatformSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Comisiones globales, en puntos básicos. Juntas tienen que dejar algo
 * para los fotógrafos.
 */
class PlatformSettingsRequest extends FormRequest
{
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
            },
        ];
    }

    /**
     * @return array{platform_fee_bps: int, max_organizer_fee_bps: int}
     */
    public function settings(): array
    {
        return [
            'platform_fee_bps' => $this->integer('platform_fee_bps'),
            'max_organizer_fee_bps' => $this->integer('max_organizer_fee_bps'),
        ];
    }
}
