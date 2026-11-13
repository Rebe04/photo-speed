<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\RejectPhotographer;
use App\Actions\Admin\VerifyPhotographer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPhotographerRequest;
use App\Models\PhotographerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class PhotographerVerificationController extends Controller
{
    public function verify(Request $request, PhotographerProfile $photographerProfile, VerifyPhotographer $verify): RedirectResponse
    {
        Gate::authorize('verify', $photographerProfile);

        $verify->handle($photographerProfile);

        if ($photographerProfile->user_id === $request->user()?->id) {
            Log::notice('Super admin verified their own photographer profile.', ['user_id' => $photographerProfile->user_id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photographer verified.')]);

        return to_route('admin.verifications.index');
    }

    public function reject(RejectPhotographerRequest $request, PhotographerProfile $photographerProfile, RejectPhotographer $reject): RedirectResponse
    {
        $reject->handle($photographerProfile, $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Application rejected.')]);

        return to_route('admin.verifications.index');
    }
}
