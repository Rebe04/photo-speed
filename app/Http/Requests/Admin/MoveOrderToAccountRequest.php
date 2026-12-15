<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use LogicException;

/**
 * La cuenta que recibe la compra (MoveOrderToAccount, 1.45): la de ese
 * correo, otra que la del comprador y habilitada. Se autoriza antes de
 * validar, como en ChangeBuyerEmailRequest.
 */
class MoveOrderToAccountRequest extends FormRequest
{
    private ?User $account = null;

    public function authorize(): bool
    {
        return $this->user()?->can('moveToAccount', $this->order()) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $buyerId = $this->order()->buyer_id;

        return [
            'email' => ['required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail) use ($buyerId): void {
                $account = User::query()->whereRaw('lower(email) = ?', [$value])->whereKeyNot($buyerId)->first();

                if ($account === null) {
                    $fail(__('That email does not belong to another account.'));

                    return;
                }

                if ($account->isDisabled()) {
                    $fail(__('That account is disabled: it cannot receive the purchase.'));

                    return;
                }

                $this->account = $account;
            }],
        ];
    }

    public function account(): User
    {
        return $this->account ?? throw new LogicException('The account is resolved during validation.');
    }

    private function order(): Order
    {
        /** @var Order $order */
        $order = $this->route('order');

        return $order;
    }
}
