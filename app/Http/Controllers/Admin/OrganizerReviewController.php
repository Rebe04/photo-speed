<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ApproveOrganizer;
use App\Actions\Admin\RejectOrganizer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectOrganizerRequest;
use App\Models\OrganizerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class OrganizerReviewController extends Controller
{
    public function approve(Request $request, OrganizerProfile $organizerProfile, ApproveOrganizer $approve): RedirectResponse
    {
        Gate::authorize('review', $organizerProfile);

        $approve->handle($organizerProfile);

        if ($organizerProfile->user_id === $request->user()?->id) {
            Log::notice('Super admin approved their own organizer request.', ['user_id' => $organizerProfile->user_id]);
        }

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
