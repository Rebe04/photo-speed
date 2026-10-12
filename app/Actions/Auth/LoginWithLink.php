<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\LoginLink;
use Carbon\CarbonInterface;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

/**
 * Entra con el enlace del correo (§4.3, tarea 1.16), que ya viene validado:
 * firmado, sin vencer y del correo actual de la cuenta. Lo gasta, y como
 * llegó al correo, lo da por verificado.
 *
 * Una cuenta con doble factor no entra todavía: queda en el paso del código,
 * como al entrar con contraseña. El enlace no lo salta.
 */
class LoginWithLink
{
    /**
     * @return bool falso si el enlace ya se había usado
     */
    public function handle(User $user, string $nonce, CarbonInterface $expiresAt, string $intended): bool
    {
        if (! LoginLink::consume($nonce, $expiresAt)) {
            return false;
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        Session::put('url.intended', $intended);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            // El paso del código es solo para quien no tiene sesión.
            Auth::guard('web')->logout();
            // Lo que espera el paso del código de Fortify (TwoFactorLoginRequest).
            Session::put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return true;
        }

        Auth::guard('web')->login($user);
        Session::regenerate();

        return true;
    }
}
