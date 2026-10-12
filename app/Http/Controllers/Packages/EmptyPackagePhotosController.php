<?php

namespace App\Http\Controllers\Packages;

use App\Actions\Packages\ChoosePackagePhotos;
use App\Actions\Packages\ResolveEmptyPackage;
use App\Actions\PublicEvents\GetUnidentifiedPhotos;
use App\Http\Controllers\Controller;
use App\Http\Requests\Packages\ChoosePackagePhotosRequest;
use App\Models\Entitlement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Paso 2 del paquete sin fotos (§3.3, 1.15b): el comprador elige hasta 20
 * fotos sin identificar del evento en las que sale.
 */
class EmptyPackagePhotosController extends Controller
{
    public function show(Entitlement $entitlement, GetUnidentifiedPhotos $photos): Response|RedirectResponse
    {
        Gate::authorize('manage', $entitlement);

        if (! ResolveEmptyPackage::open($entitlement)) {
            return to_route('packages.show', $entitlement);
        }

        return Inertia::render('public/packages/photos', [
            ...$photos->handle($entitlement->event),
            'package' => [
                'id' => $entitlement->id,
                'deadline' => $entitlement->event->emptyPackageDeadline()?->toIso8601String(),
                'maxPhotos' => ChoosePackagePhotos::MAX_PHOTOS,
            ],
        ]);
    }

    public function store(ChoosePackagePhotosRequest $request, Entitlement $entitlement, ChoosePackagePhotos $choose): RedirectResponse
    {
        $choose->handle($entitlement, $request->photoIds());

        return to_route('packages.show', $entitlement);
    }
}
