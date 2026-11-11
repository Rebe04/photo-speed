<?php

namespace App\Actions\Admin\Users;

use App\Models\User;
use App\Notifications\AccountDisabled;
use App\Notifications\AccountEnabled;
use Illuminate\Support\Facades\Log;

/**
 * Deshabilita o habilita una cuenta (tarea 1.25). Deshabilitada no puede
 * entrar (EnsureAccountIsEnabled), pero nada más cambia: sus fotos y
 * eventos siguen a la venta y su saldo sigue en el libro. Al usuario le
 * llega un correo, con el motivo al deshabilitarla.
 */
class SetUserDisabled
{
    public function disable(User $user, User $admin, string $reason): void
    {
        if ($user->isDisabled()) {
            return;
        }

        $user->forceFill([
            'disabled_at' => now(),
            'disabled_reason' => $reason,
            'disabled_by' => $admin->id,
        ])->save();

        $user->notify(new AccountDisabled($reason));

        Log::info('Admin disabled an account.', ['admin_id' => $admin->id, 'user_id' => $user->id]);
    }

    public function enable(User $user, User $admin): void
    {
        if (! $user->isDisabled()) {
            return;
        }

        $user->forceFill([
            'disabled_at' => null,
            'disabled_reason' => null,
            'disabled_by' => null,
        ])->save();

        $user->notify(new AccountEnabled);

        Log::info('Admin enabled an account.', ['admin_id' => $admin->id, 'user_id' => $user->id]);
    }
}
