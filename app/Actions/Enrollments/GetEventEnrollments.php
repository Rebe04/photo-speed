<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;

/**
 * Props de resources/js/pages/organizer/events/photographers.tsx: los
 * inscritos del evento, primero las solicitudes por resolver (las más
 * antiguas arriba), luego los aprobados y al final los rechazados.
 */
class GetEventEnrollments
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event, User $organizer): array
    {
        $event->loadMissing('rules');

        $order = [EnrollmentStatus::Pending, EnrollmentStatus::Approved, EnrollmentStatus::Rejected];

        $enrollments = $event->enrollments()
            ->with('photographer.photographerProfile')
            ->oldest()
            ->oldest('id')
            ->get()
            ->sortBy(fn (EventPhotographer $enrollment): int|false => array_search($enrollment->status, $order, true), SORT_REGULAR)
            ->values();

        $approved = $enrollments->filter->isApproved()->count();

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'eventDate' => $event->event_date->toDateString(),
                // Sin dorsales no hay pestaña «Dorsales» (1.23).
                'usesBibs' => $event->uses_bibs,
                // Patrocinado: sin cupones (§3.6, 1.28).
                'sponsored' => $event->sponsored,
            ],
            'enrollment' => [
                'mode' => $event->rules?->enrollment_mode->value,
                'closesAt' => $event->enrollmentClosesAt()?->toIso8601String(),
                'isOpen' => $event->isOpenForEnrollment(),
                'maxPhotographers' => $event->rules?->max_photographers,
                'approved' => $approved,
                'spotsLeft' => $event->photographerSpotsLeft($approved),
            ],
            'photographers' => array_values($enrollments->map(fn (EventPhotographer $enrollment): array => [
                'id' => $enrollment->id,
                'status' => $enrollment->status->value,
                'name' => $enrollment->photographer->photographerProfile->display_name ?? $enrollment->photographer->name,
                'city' => $enrollment->photographer->photographerProfile?->city,
                'instagram' => $enrollment->photographer->photographerProfile?->instagram,
                'verified' => (bool) $enrollment->photographer->photographerProfile?->isVerified(),
                'photosCount' => $enrollment->photos_count,
                'requestedAt' => $enrollment->created_at?->toIso8601String(),
                'rejectionReason' => $enrollment->rejection_reason,
                'canReview' => $organizer->can('review', $enrollment),
            ])->all()),
            'rulesMissing' => $event->rules === null,
            // El superadmin invita aunque las inscripciones cerraron (InvitePhotographer).
            'canInvite' => $organizer->can('invitePhotographers', $event),
        ];
    }
}
