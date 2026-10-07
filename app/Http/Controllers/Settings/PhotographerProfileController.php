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

class PhotographerProfileController extends Controller
{
    public function edit(Request $request, GetIdentityFormData $identity): Response
    {
        Gate::authorize('edit', PhotographerProfile::class);

        /** @var User $user */
        $user = $request->user();
        $profile = $user->photographerProfile;

        return Inertia::render('settings/photographer-profile', [
            'profile' => $profile === null ? null : [
                'displayName' => $profile->display_name,
                'bio' => $profile->bio,
                'instagram' => $profile->instagram,
                'city' => $profile->city,
                'verified' => $profile->isVerified(),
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
