<?php

namespace App\Http\Controllers\Organizer;

use App\Actions\Enrollments\ApproveEnrollment;
use App\Actions\Enrollments\GetEventEnrollments;
use App\Actions\Enrollments\InvitePhotographer;
use App\Actions\Enrollments\RejectEnrollment;
use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\InvitePhotographerRequest;
use App\Http\Requests\Organizer\RejectEnrollmentRequest;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fotógrafos inscritos en el evento: el organizador aprueba, rechaza o
 * retira mientras las inscripciones sigan abiertas.
 */
class EventPhotographerController extends Controller
{
    public function index(Request $request, Event $event, GetEventEnrollments $enrollments): Response
    {
        Gate::authorize('update', $event);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('organizer/events/photographers', $enrollments->handle($event, $user));
    }

    public function approve(Event $event, EventPhotographer $enrollment, ApproveEnrollment $approve): RedirectResponse
    {
        Gate::authorize('review', $enrollment);

        $approve->handle($enrollment);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photographer approved.')]);

        return to_route('organizer.events.photographers.index', $event);
    }

    public function invite(InvitePhotographerRequest $request, Event $event, InvitePhotographer $invite): RedirectResponse
    {
        $invite->handle($event, $request->validated('email'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Photographer invited. We emailed them.')]);

        return to_route('organizer.events.photographers.index', $event);
    }

    public function reject(RejectEnrollmentRequest $request, Event $event, EventPhotographer $enrollment, RejectEnrollment $reject): RedirectResponse
    {
        $wasApproved = $enrollment->status === EnrollmentStatus::Approved;

        $reject->handle($enrollment, $request->validated('reason'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $wasApproved
            ? __('Photographer removed from the event.')
            : __('Request rejected.')]);

        return to_route('organizer.events.photographers.index', $event);
    }
}
