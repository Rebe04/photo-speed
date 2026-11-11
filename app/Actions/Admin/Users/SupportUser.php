<?php

namespace App\Actions\Admin\Users;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Acciones de soporte del admin sobre una cuenta (tarea 1.25). El admin
 * nunca escribe ni ve la contraseña de nadie: le envía al usuario el mismo
 * enlace de «olvidé mi contraseña». Cada acción queda en el log con quién
 * la hizo.
 */
class SupportUser
{
    public function __construct(private readonly DisableTwoFactorAuthentication $disableTwoFactor) {}

    /**
     * @return bool falso si ya se le envió uno hace muy poco
     */
    public function sendPasswordResetLink(User $user, User $admin): bool
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        $this->log('sent a password reset link', $user, $admin, ['status' => $status]);

        return $status === Password::RESET_LINK_SENT;
    }

    public function resendEmailVerification(User $user, User $admin): void
    {
        if ($user->hasVerifiedEmail()) {
            return;
        }

        $user->sendEmailVerificationNotification();

        $this->log('resent the email verification', $user, $admin);
    }

    /**
     * Para quien perdió el celular: al entrar la puede activar de nuevo.
     */
    public function resetTwoFactor(User $user, User $admin): void
    {
        ($this->disableTwoFactor)($user);

        $this->log('turned off two-factor authentication', $user, $admin);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $action, User $user, User $admin, array $context = []): void
    {
        Log::info("Admin {$action}.", ['admin_id' => $admin->id, 'user_id' => $user->id, ...$context]);
    }
}
