<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class PayoutAccountPolicy
{
    /**
     * Solo quien recibe dinero de las ventas registra una cuenta de pago.
     */
    public function edit(User $user): bool
    {
        return $user->hasAnyRole([Role::Photographer, Role::Organizer]);
    }
}
