<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => $this->currentPasswordRules(),
        ];
    }

    /**
     * Las órdenes y las fotos se conservan (§12, decisión 10): una cuenta
     * que las tiene no se borra desde la app.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->user();

            if ($validator->errors()->isEmpty() && ($user->orders()->exists() || $user->photos()->exists())) {
                $validator->errors()->add('password', __('Your account has purchases or photos. Write to support to delete it.'));
            }
        }];
    }
}
