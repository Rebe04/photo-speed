<?php

namespace App\Actions\Payouts;

use App\Enums\PayoutMethod;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Notifications\PayoutAccountUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra o reemplaza la cuenta donde cobra el usuario. El titular es
 * siempre el propio usuario: su nombre y documento se copian a la cuenta y
 * no se aceptan cuentas de terceros.
 */
class UpdatePayoutAccount
{
    /**
     * `$destination` lleva los campos del método: banco, tipo y número de
     * cuenta para transferencia, o el celular para Nequi.
     *
     * @param  array{bank: string, account_type: string, account_number: string}|array{phone: string}  $destination
     */
    public function handle(User $user, PayoutMethod $method, array $destination): PayoutAccount
    {
        if (! $user->hasIdentityDocument()) {
            throw ValidationException::withMessages([
                'method' => __('Add your identity document before registering a payout account.'),
            ]);
        }

        $holder = [
            'holder_name' => $user->name,
            'holder_document_type' => $user->document_type->value,
            'holder_document_number' => $user->document_number,
        ];

        $details = [...$destination, ...$holder];

        return DB::transaction(function () use ($user, $method, $details): PayoutAccount {
            $account = $user->payoutAccount()->updateOrCreate([], [
                'method' => $method,
                'details' => $details,
            ]);

            $user->notify(new PayoutAccountUpdated($account));

            return $account;
        });
    }
}
