<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Profiles\GetIdentityFormData;
use App\Actions\Profiles\UpdatePhotographerProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PhotographerProfileUpdateRequest;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Perfil del fotógrafo y su postulación para la verificación. Quien todavía
 * no es fotógrafo ve aquí cómo pedir el rol (1.3b).
 */
class PhotographerProfileController extends Controller
{
    public function edit(Request $request, GetIdentityFormData $identity): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->can('become', PhotographerProfile::class)) {
            return Inertia::render('settings/become-photographer');
        }

        Gate::authorize('edit', PhotographerProfile::class);

        $profile = $user->photographerProfile;

        return Inertia::render('settings/photographer-profile', [
            'profile' => $profile === null ? null : [
                'displayName' => $profile->display_name,
                'bio' => $profile->bio,
                'instagram' => $profile->instagram,
                'city' => $profile->city,
                'verified' => $profile->isVerified(),
            ],
            'application' => [
                'status' => match (true) {
                    $profile === null => 'draft',
                    $profile->isVerified() => 'verified',
                    $profile->isSubmitted() => 'submitted',
                    $profile->isRejected() => 'rejected',
                    default => 'draft',
                },
                'rejectionReason' => $profile?->isRejected() ? $profile->rejection_reason : null,
                'ready' => $profile !== null && $profile->isReady(),
            ],
            'identity' => $identity->handle($user),
            'hasPayoutAccount' => $user->payoutAccount()->exists(),
        ]);
    }

    public function update(PhotographerProfileUpdateRequest $request, UpdatePhotographerProfile $updateProfile): RedirectResponse
    {
        $updateProfile->handle($request->user(), $request->profileData(), $request->identityData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photographer profile saved.')]);

        return to_route('photographer-profile.edit');
    }
}
