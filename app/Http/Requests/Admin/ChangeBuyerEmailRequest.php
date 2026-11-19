<?php

namespace App\Http\Requests\Admin;

use App\Models\Order;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * El correo corregido del comprador (ChangeBuyerEmail, 1.26). Se autoriza
 * antes de validar: sin permiso, nadie averigua qué correos tienen cuenta.
 * Se guarda en minúscula, como en el checkout (ResolveBuyer).
 */
class ChangeBuyerEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('changeBuyerEmail', $this->order()) ?? false;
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
                if (User::query()->whereRaw('lower(email) = ?', [$value])->whereKeyNot($buyerId)->exists()) {
                    $fail(__('That email belongs to another account.'));
                }
            }],
        ];
    }

    public function email(): string
    {
        return $this->string('email')->toString();
    }

    private function order(): Order
    {
        /** @var Order $order */
        $order = $this->route('order');

        return $order;
    }
}
