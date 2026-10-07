<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\VerifyPhotographer;
use App\Http\Controllers\Controller;
use App\Models\PhotographerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PhotographerVerificationController extends Controller
{
    public function __invoke(PhotographerProfile $photographerProfile, VerifyPhotographer $verify): RedirectResponse
    {
        Gate::authorize('verify', $photographerProfile);

        $verify->handle($photographerProfile);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photographer verified.')]);

        return to_route('admin.verifications.index');
    }
}
