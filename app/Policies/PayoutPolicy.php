<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payout;
use App\Models\User;

/**
 * El libro contable y las liquidaciones los maneja el admin (1.18). Nadie
 * registra ni cancela su propia liquidación, tampoco un admin que además
 * fotografía u organiza: lo hace otro admin, como las verificaciones
 * (§2.2). La excepción es el superadmin, que maneja también la suya. Si una
 * liquidación todavía se puede pagar o cancelar lo deciden las acciones.
 */
class PayoutPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    /**
     * Registrar y cancelar las liquidaciones de esa persona.
     */
    public function manage(User $user, User $beneficiary): bool
    {
        return $user->hasRole(Role::Admin) && ($user->isNot($beneficiary) || $user->isSuperAdmin());
    }

    public function update(User $user, Payout $payout): bool
    {
        return $user->hasRole(Role::Admin) && ($payout->beneficiary_id !== $user->id || $user->isSuperAdmin());
    }

    /**
     * «Liquidar ahora», de un evento o de todos (RunSettlement, 1.42): solo
     * el superadmin, que asume las devoluciones de lo ya liquidado.
     */
    public function settle(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Payout $payout): bool
    {
        return $this->update($user, $payout);
    }
}
