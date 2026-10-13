<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\RejectPhotographer;
use App\Actions\Admin\VerifyPhotographer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPhotographerRequest;
use App\Models\PhotographerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PhotographerVerificationController extends Controller
{
    public function verify(PhotographerProfile $photographerProfile, VerifyPhotographer $verify): RedirectResponse
    {
        Gate::authorize('verify', $photographerProfile);

        $verify->handle($photographerProfile);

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
