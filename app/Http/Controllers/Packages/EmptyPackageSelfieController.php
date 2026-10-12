<?php

namespace App\Http\Controllers\Packages;

use App\Actions\Faces\RecordFaceConsent;
use App\Actions\Packages\ConfirmPackageSelfie;
use App\Actions\Packages\GetEmptyPackage;
use App\Actions\Packages\ResolveEmptyPackage;
use App\Actions\PublicEvents\GetSelfieResults;
use App\Actions\PublicEvents\SearchPhotosBySelfie;
use App\Enums\FaceConsentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\Packages\PackageSelfieRequest;
use App\Models\Entitlement;
use App\Support\Selfie;
use App\Support\SelfieMatch;
use Aws\Rekognition\Exception\RekognitionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Paso 1 del paquete sin fotos (§3.3, 1.15b): el comprador se busca con un
 * selfie en el evento del paquete y confirma la persona que encontró. El
 * selfie se procesa en el request y se descarta (§6): solo el resultado
 * queda en la sesión.
 */
class EmptyPackageSelfieController extends Controller
{
    public function store(PackageSelfieRequest $request, Entitlement $entitlement, RecordFaceConsent $consent, SearchPhotosBySelfie $search): RedirectResponse
    {
        if (! ResolveEmptyPackage::open($entitlement)) {
            throw ResolveEmptyPackage::closed();
        }

        $consent->handle($request, FaceConsentPurpose::Search, $request->user() === null ? $entitlement->buyer_email : null, $entitlement->event);

        try {
            $match = $search->handle($entitlement->event, Selfie::bytes($request->selfie()));
        } catch (RekognitionException $exception) {
            report($exception);

            throw ValidationException::withMessages(['selfie' => __('We could not search your photos. Try again in a few minutes.')]);
        }

        $request->session()->put(GetEmptyPackage::selfieSessionKey($entitlement), $match->toArray());

        return to_route('packages.show', $entitlement);
    }

    public function confirm(Request $request, Entitlement $entitlement, GetSelfieResults $results, ConfirmPackageSelfie $confirm): RedirectResponse
    {
        Gate::authorize('manage', $entitlement);

        $key = GetEmptyPackage::selfieSessionKey($entitlement);
        $match = SelfieMatch::fromSession($request->session()->get($key));

        $confirm->handle($entitlement, $match !== null ? $results->person($entitlement->event, $match) : null);
        $request->session()->forget($key);

        return to_route('packages.show', $entitlement);
    }
}
