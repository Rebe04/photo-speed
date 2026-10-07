<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Profiles\GetIdentityFormData;
use App\Actions\Profiles\SubmitOrganizerProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\OrganizerProfileUpdateRequest;
use App\Models\OrganizerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Solicitud para organizar eventos y, una vez aprobada, perfil del
 * organizador.
 */
class OrganizerProfileController extends Controller
{
    public function edit(Request $request, GetIdentityFormData $identity): Response
    {
        Gate::authorize('edit', OrganizerProfile::class);

        /** @var User $user */
        $user = $request->user();
        $profile = $user->organizerProfile;

        return Inertia::render('settings/organizer-profile', [
            'profile' => $profile === null ? null : [
                'organizationName' => $profile->organization_name,
                'nit' => $profile->nit,
                'status' => $profile->status->value,
                'rejectionReason' => $profile->rejection_reason,
            ],
            'identity' => $identity->handle($user),
        ]);
    }

    public function update(OrganizerProfileUpdateRequest $request, SubmitOrganizerProfile $submitProfile): RedirectResponse
    {
        $profile = $submitProfile->handle($request->user(), $request->profileData(), $request->identityData());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $profile->isApproved()
                ? __('Organizer profile saved.')
                : __('Request sent. We will email you when it is reviewed.'),
        ]);

        return to_route('organizer-profile.edit');
    }
}
