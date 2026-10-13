<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Profiles\BecomePhotographer;
use App\Actions\Profiles\SubmitPhotographerApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\BecomePhotographerRequest;
use App\Models\PhotographerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Pedir el rol de fotógrafo desde la cuenta y enviar la postulación a
 * revisión (§2.2, tarea 1.3b).
 */
class PhotographerApplicationController extends Controller
{
    public function become(BecomePhotographerRequest $request, BecomePhotographer $become): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $become->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You can now sell your photos. Complete your application to enroll in events.')]);

        return to_route('photographer-profile.edit');
    }

    public function submit(Request $request, SubmitPhotographerApplication $submit): RedirectResponse
    {
        Gate::authorize('edit', PhotographerProfile::class);

        /** @var User $user */
        $user = $request->user();
        $submit->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Application sent. We will email you when it is reviewed.')]);

        return to_route('photographer-profile.edit');
    }
}
