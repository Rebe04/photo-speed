<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\LoginLink;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Entra con el enlace del correo (§4.3, tarea 1.16), que ya viene revisado
 * (LoginLink::inspect): firmado, sin vencer y del correo actual de la
 * cuenta. Lo gasta, y como llegó al correo, lo da por verificado.
 *
 * Una cuenta con doble factor no entra todavía: queda en el paso del código,
 * como al entrar con contraseña. El enlace no lo salta.
 */
class LoginWithLink
{
    /**
     * @return bool falso si el enlace ya se había usado
     */
    public function handle(Request $request, User $user): bool
    {
        if (! LoginLink::consume($request, $user)) {
            return false;
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        $session = $request->session();
        $session->put('url.intended', LoginLink::destination($request));

        if ($user->hasEnabledTwoFactorAuthentication()) {
            // El paso del código es solo para quien no tiene sesión.
            Auth::guard('web')->logout();
            // Lo que espera el paso del código de Fortify (TwoFactorLoginRequest).
            $session->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return true;
        }

        Auth::guard('web')->login($user);
        $session->regenerate();

        return true;
    }
}
