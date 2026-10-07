<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ApproveOrganizer;
use App\Actions\Admin\RejectOrganizer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectOrganizerRequest;
use App\Models\OrganizerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class OrganizerReviewController extends Controller
{
    public function approve(OrganizerProfile $organizerProfile, ApproveOrganizer $approve): RedirectResponse
    {
        Gate::authorize('review', $organizerProfile);

        $approve->handle($organizerProfile);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organizer approved.')]);

        return to_route('admin.verifications.index');
    }

    public function reject(RejectOrganizerRequest $request, OrganizerProfile $organizerProfile, RejectOrganizer $reject): RedirectResponse
    {
        $reject->handle($organizerProfile, $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Request rejected.')]);

        return to_route('admin.verifications.index');
    }
}
