<?php

namespace App\Http\Controllers\Photographer;

use App\Actions\Enrollments\AcceptSharedDiscount;
use App\Actions\Enrollments\AcceptSponsoredTerms;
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

        $enrollment = $enroll->handle(
            $event,
            $user,
            $request->boolean('accept_guidelines'),
            $request->boolean('accept_shared_discount'),
            $request->boolean('accept_sponsored'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $enrollment->status === EnrollmentStatus::Approved
            ? __('You are enrolled. See you at the event.')
            : __('Request sent. We will email you when the organizer decides.')]);

        return to_route('photographer.events.show', $event);
    }

    /**
     * Acepta el compartido del evento máximo que el organizador activó o
     * subió (§3.5, 1.27b): sin aceptarlo no sube fotos.
     */
    public function acceptSharedDiscount(Request $request, Event $event, AcceptSharedDiscount $accept): RedirectResponse
    {
        Gate::authorize('enroll', $event);

        /** @var User $user */
        $user = $request->user();

        $accept->handle($event, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shared discount accepted. You can upload photos again.')]);

        return to_route('photographer.events.show', $event);
    }

    /**
     * Acepta el modo del evento que el superadmin cambió después de
     * publicarlo (§3.6, 1.28): sin aceptarlo no sube fotos.
     */
    public function acceptSponsoredTerms(Request $request, Event $event, AcceptSponsoredTerms $accept): RedirectResponse
    {
        Gate::authorize('enroll', $event);

        /** @var User $user */
        $user = $request->user();

        $accept->handle($event, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Conditions accepted. You can upload photos again.')]);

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
