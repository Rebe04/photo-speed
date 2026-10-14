<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;

/**
 * Las devoluciones de pagos sobrantes las maneja el admin (1.18b). Como en
 * las liquidaciones (PayoutPolicy), nadie registra la devolución de su
 * propia compra: la registra otro admin. Si todavía hay que devolverlo lo
 * decide la acción.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $user->hasRole(Role::Admin) && $payment->order->buyer_id !== $user->id;
    }
}
