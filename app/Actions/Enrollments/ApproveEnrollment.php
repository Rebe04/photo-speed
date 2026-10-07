<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Notifications\EnrollmentApproved;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El organizador aprueba una solicitud pendiente, o a un fotógrafo que había
 * rechazado, mientras las inscripciones sigan abiertas y haya cupo.
 */
class ApproveEnrollment
{
    /**
     * @throws ValidationException si las inscripciones cerraron o no hay cupo.
     */
    public function handle(EventPhotographer $enrollment): EventPhotographer
    {
        return DB::transaction(function () use ($enrollment): EventPhotographer {
            $event = Event::query()->with('rules')->lockForUpdate()->findOrFail($enrollment->event_id);
            $enrollment = EventPhotographer::query()->findOrFail($enrollment->id);

            if ($enrollment->isApproved()) {
                return $enrollment;
            }

            if (! $event->isOpenForEnrollment()) {
                throw ValidationException::withMessages(['enrollment' => __('Enrollment for this event is closed.')]);
            }

            if ($event->photographerSpotsLeft() === 0) {
                throw ValidationException::withMessages(['enrollment' => __('This event has no photographer spots left.')]);
            }

            $enrollment->status = EnrollmentStatus::Approved;
            $enrollment->rejection_reason = null;
            $enrollment->decided_at = now();
            $enrollment->save();

            $enrollment->photographer->notify(new EnrollmentApproved($enrollment));

            return $enrollment;
        });
    }
}
