<?php

namespace App\Policies;

use App\Models\Entitlement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * La página de un paquete sin fotos (1.15b) la ve la cuenta que lo compró
 * o, sin sesión, quien abrió el enlace firmado del correo en este navegador
 * (EmptyPackageLink). Para los demás no existe.
 */
class EntitlementPolicy
{
    /** Clave de la sesión con los paquetes que se abrieron desde el correo. */
    public const string SESSION_KEY = 'packages.opened';

    public function manage(?User $user, Entitlement $entitlement): Response
    {
        $opened = (array) session(self::SESSION_KEY, []);

        return $user?->id === $entitlement->buyer_id || in_array($entitlement->id, $opened, true)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
