<?php

namespace App\Http\Requests\Settings;

use App\Enums\BankAccountType;
use App\Enums\PayoutMethod;
use App\Models\PayoutAccount;
use App\Support\Banks;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayoutAccountUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('edit', PayoutAccount::class);
    }

    protected function prepareForValidation(): void
    {
        $nequiPhone = preg_replace('/\D/', '', (string) $this->input('nequi_phone'));

        if (strlen($nequiPhone) === 12 && str_starts_with($nequiPhone, '57')) {
            $nequiPhone = substr($nequiPhone, 2);
        }

        $this->merge([
            'nequi_phone' => $nequiPhone,
            'account_number' => preg_replace('/[\s\-]/', '', (string) $this->input('account_number')),
        ]);
    }

    /**
     * Solo se validan, y se guardan, los campos del método elegido.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isBank = $this->input('method') === PayoutMethod::BankTransfer->value;
        $isNequi = $this->input('method') === PayoutMethod::Nequi->value;

        return [
            'method' => ['required', Rule::enum(PayoutMethod::class)],
            'bank' => [Rule::excludeIf(! $isBank), 'required', Rule::in(Banks::keys())],
            'bank_account_type' => [Rule::excludeIf(! $isBank), 'required', Rule::enum(BankAccountType::class)],
            'account_number' => [Rule::excludeIf(! $isBank), 'required', 'regex:/^\d{6,20}$/'],
            'nequi_phone' => [Rule::excludeIf(! $isNequi), 'required', 'regex:/^3\d{9}$/'],
        ];
    }

    public function payoutMethod(): PayoutMethod
    {
        return PayoutMethod::from($this->string('method')->toString());
    }

    /**
     * Los campos del método elegido, con los nombres que se guardan en
     * payout_accounts.details.
     *
     * @return array{bank: string, account_type: string, account_number: string}|array{phone: string}
     */
    public function destination(): array
    {
        return match ($this->payoutMethod()) {
            PayoutMethod::BankTransfer => [
                'bank' => $this->string('bank')->toString(),
                'account_type' => $this->string('bank_account_type')->toString(),
                'account_number' => $this->string('account_number')->toString(),
            ],
            PayoutMethod::Nequi => [
                'phone' => $this->string('nequi_phone')->toString(),
            ],
        };
    }
}
