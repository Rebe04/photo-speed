<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pide confirmar la contraseña, si la cuenta tiene una. Las cuentas creadas
 * en el checkout entran con el enlace del correo y no tienen contraseña que
 * confirmar (1.16): sin esto no podrían llegar a crearla.
 */
class RequirePasswordWhenSet extends RequirePassword
{
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null): Response
    {
        if ($request->user() !== null && $request->user()->password === null) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
