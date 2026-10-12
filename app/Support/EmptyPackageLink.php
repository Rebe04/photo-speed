<?php

namespace App\Support;

use App\Models\Entitlement;
use Illuminate\Support\Facades\URL;

/**
 * El enlace del correo a la página de un paquete sin fotos (§3.3, 1.15b).
 * Va firmado y vence con el plazo: las cuentas creadas en el checkout no
 * tienen contraseña, y «Mis compras» con enlace mágico llega en la 1.16.
 * Quien lo abre queda con acceso al paquete en su sesión (EntitlementPolicy).
 */
final class EmptyPackageLink
{
    public static function for(Entitlement $entitlement): string
    {
        $deadline = $entitlement->event->emptyPackageDeadline() ?? now()->addDays((int) config('photospeed.empty_package_days'));

        return URL::temporarySignedRoute('packages.show', $deadline, ['entitlement' => $entitlement->id]);
    }
}
