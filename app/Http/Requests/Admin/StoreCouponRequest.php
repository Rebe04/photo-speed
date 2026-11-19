<?php

namespace App\Http\Requests\Admin;

use App\Enums\CouponDiscountType;
use App\Enums\CouponFunding;
use App\Models\Coupon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Crear un cupón (docs/ESPECIFICACION.md §3.5, tarea 1.27), solo el
 * superadmin. El código es opcional: sin él se genera uno. El porcentaje
 * llega como «5» o «12,5» y se guarda en puntos básicos. El 100 % solo
 * existe en los de la plataforma; el compartido llega hasta el 99 %. Las
 * fechas son hora de Colombia.
 */
class StoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Coupon::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $code = Coupon::normalizeCode((string) $this->input('code'));
        $email = trim((string) $this->input('email'));
        $campaign = trim((string) preg_replace('/\s+/', ' ', (string) $this->input('campaign')));
        $message = trim(str_replace("\r\n", "\n", (string) $this->input('message')));

        $this->merge([
            'code' => $code === '' ? null : $code,
            'percent' => $this->filled('percent') ? str_replace(',', '.', trim((string) $this->input('percent'))) : null,
            'email' => $email === '' ? null : mb_strtolower($email),
            'campaign' => $campaign === '' ? null : $campaign,
            'message' => $message === '' ? null : $message,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $percent = $this->input('discount_type') === CouponDiscountType::Percent->value;
        $maxPercent = $this->input('funding') === CouponFunding::Shared->value ? Coupon::MAX_SHARED_BPS / 100 : 100;

        return [
            'code' => ['nullable', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')],
            // Los del organizador se crean en su panel (1.27b).
            'funding' => ['required', (new Enum(CouponFunding::class))->only(CouponFunding::admin())],
            'discount_type' => ['required', new Enum(CouponDiscountType::class)],
            'percent' => $percent
                ? ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.$maxPercent]
                : ['exclude'],
            'amount' => $percent
                ? ['exclude']
                : ['required', 'integer', 'min:1', 'max:5000000'],
            'event_id' => ['nullable', 'integer', Rule::exists('events', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:now', 'after:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_uses_per_buyer' => ['required', 'integer', 'min:1', 'max:1000'],
            'email' => [$this->boolean('send') ? 'required' : 'nullable', 'string', 'email', 'max:255'],
            'campaign' => ['nullable', 'string', 'max:80'],
            // El correo del código personal: su mensaje y si se envía ya.
            'message' => ['nullable', 'string', 'max:'.Coupon::MAX_MESSAGE],
            'send' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('Use only letters, numbers, hyphens and underscores.'),
            'code.unique' => __('That code already exists.'),
            'email.required' => __('To send it, write the email.'),
            'percent.max' => $this->input('funding') === CouponFunding::Shared->value
                ? __('A shared coupon goes up to 99%. Only platform coupons can be free.')
                : __('The discount goes up to 100%.'),
        ];
    }

    /**
     * Lo que se guarda, con el porcentaje en puntos básicos y las fechas en
     * hora de Colombia.
     *
     * @return array<string, mixed>
     */
    public function coupon(): array
    {
        $percent = $this->input('discount_type') === CouponDiscountType::Percent->value;
        $timezone = (string) config('app.timezone');

        return [
            'code' => $this->input('code'),
            'funding' => $this->input('funding'),
            'discount_type' => $this->input('discount_type'),
            'percent_bps' => $percent ? (int) round((float) $this->input('percent') * 100) : null,
            'amount' => $percent ? null : $this->integer('amount'),
            'event_id' => $this->filled('event_id') ? $this->integer('event_id') : null,
            'starts_at' => $this->date('starts_at', null, $timezone),
            'ends_at' => $this->date('ends_at', null, $timezone),
            'max_uses' => $this->filled('max_uses') ? $this->integer('max_uses') : null,
            'max_uses_per_buyer' => $this->integer('max_uses_per_buyer'),
            'email' => $this->input('email'),
            'campaign' => $this->input('campaign'),
            // Solo el código personal se envía por correo.
            'message' => $this->input('email') === null ? null : $this->input('message'),
        ];
    }

    /**
     * Enviarlo de una vez a su correo.
     */
    public function send(): bool
    {
        return $this->boolean('send') && $this->input('email') !== null;
    }
}
