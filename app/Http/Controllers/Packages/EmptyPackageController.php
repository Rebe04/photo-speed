<?php

namespace App\Http\Controllers\Packages;

use App\Actions\Packages\GetEmptyPackage;
use App\Actions\Packages\RefundEmptyPackage;
use App\Http\Controllers\Controller;
use App\Models\Entitlement;
use App\Policies\EntitlementPolicy;
use App\Support\SelfieMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La página de un paquete sin fotos (docs/ESPECIFICACION.md §3.3, tarea
 * 1.15b): los pasos para encontrar las fotos del comprador o pedir la
 * devolución, hasta el plazo. Se llega con el enlace firmado del correo.
 */
class EmptyPackageController extends Controller
{
    public function show(Request $request, Entitlement $entitlement, GetEmptyPackage $data): Response|RedirectResponse
    {
        // El enlace del correo deja el paquete en la sesión y sigue sin la firma en la URL.
        if ($request->hasValidSignature()) {
            $opened = (array) $request->session()->get(EntitlementPolicy::SESSION_KEY, []);
            $request->session()->put(EntitlementPolicy::SESSION_KEY, array_values(array_unique([...$opened, $entitlement->id])));

            return to_route('packages.show', $entitlement);
        }

        Gate::authorize('manage', $entitlement);
        abort_unless($entitlement->wasEmptyPackage(), 404);

        $match = SelfieMatch::fromSession($request->session()->get(GetEmptyPackage::selfieSessionKey($entitlement)));

        return Inertia::render('public/packages/show', $data->handle($entitlement, $match));
    }

    public function refund(Entitlement $entitlement, RefundEmptyPackage $refund): RedirectResponse
    {
        Gate::authorize('manage', $entitlement);

        $refund->handle($entitlement);

        return to_route('packages.show', $entitlement);
    }
}
