<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payout;
use App\Models\User;

/**
 * El libro contable y las liquidaciones los maneja el admin (1.18). Nadie
 * maneja su propia liquidación, tampoco un admin que además fotografía u
 * organiza: la prepara y la registra otro admin, como las verificaciones
 * (§2.2). La excepción es el superadmin, que maneja también la suya. Si una
 * liquidación todavía se puede pagar o cancelar lo deciden las acciones.
 */
class PayoutPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }

    public function create(User $user, User $beneficiary): bool
    {
        return $user->hasRole(Role::Admin) && ($user->isNot($beneficiary) || $user->isSuperAdmin());
    }

    public function update(User $user, Payout $payout): bool
    {
        return $user->hasRole(Role::Admin) && ($payout->beneficiary_id !== $user->id || $user->isSuperAdmin());
    }

    /**
     * «Liquidar ahora» un evento con la subida cerrada (ReleaseEventBalances):
     * solo el superadmin, que asume los retractos de lo ya pagado.
     */
    public function releaseEvent(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Payout $payout): bool
    {
        return $this->update($user, $payout);
    }
}
