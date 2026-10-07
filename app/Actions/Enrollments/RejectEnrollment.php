<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Notifications\EnrollmentRejected;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El organizador rechaza una solicitud pendiente o retira a un fotógrafo ya
 * aprobado, con un motivo opcional. Solo mientras las inscripciones sigan
 * abiertas: después, el fotógrafo ya cuenta con su lugar para el evento.
 */
class RejectEnrollment
{
    /**
     * @throws ValidationException si las inscripciones cerraron.
     */
    public function handle(EventPhotographer $enrollment, ?string $reason): EventPhotographer
    {
        return DB::transaction(function () use ($enrollment, $reason): EventPhotographer {
            $event = Event::query()->with('rules')->lockForUpdate()->findOrFail($enrollment->event_id);
            $enrollment = EventPhotographer::query()->findOrFail($enrollment->id);

            if ($enrollment->status === EnrollmentStatus::Rejected) {
                return $enrollment;
            }

            if (! $event->isOpenForEnrollment()) {
                throw ValidationException::withMessages(['enrollment' => __('Enrollment for this event is closed.')]);
            }

            $wasApproved = $enrollment->isApproved();

            $enrollment->status = EnrollmentStatus::Rejected;
            $enrollment->rejection_reason = $reason;
            $enrollment->decided_at = now();
            $enrollment->save();

            $enrollment->photographer->notify(new EnrollmentRejected($enrollment, removed: $wasApproved));

            return $enrollment;
        });
    }
}
