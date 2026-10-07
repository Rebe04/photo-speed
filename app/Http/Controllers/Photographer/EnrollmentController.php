<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Enrollments\EnrollPhotographer;
use App\Actions\Enrollments\WithdrawEnrollment;
use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Photographer\EnrollRequest;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * El fotógrafo se inscribe a un evento o se retira de él.
 */
class EnrollmentController extends Controller
{
    public function store(EnrollRequest $request, Event $event, EnrollPhotographer $enroll): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $enrollment = $enroll->handle($event, $user, $request->boolean('accept_guidelines'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $enrollment->status === EnrollmentStatus::Approved
            ? __('You are enrolled. See you at the event.')
            : __('Request sent. We will email you when the organizer decides.')]);

        return to_route('photographer.events.show', $event);
    }

    public function destroy(Request $request, Event $event, WithdrawEnrollment $withdraw): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $enrollment = $event->enrollments()->where('user_id', $user->id)->firstOrFail();

        Gate::authorize('delete', $enrollment);

        $withdraw->handle($enrollment);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You left the event.')]);

        return to_route('photographer.events.show', $event);
    }
}
