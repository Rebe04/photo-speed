<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El fotógrafo cancela su solicitud o deja su cupo, mientras las
 * inscripciones sigan abiertas y no haya subido fotos. La inscripción se
 * borra: puede volver a inscribirse antes del cierre. Una rechazada no se
 * borra, para que no vuelva a pedir cupo.
 */
class WithdrawEnrollment
{
    /**
     * @throws ValidationException si ya no se puede retirar.
     */
    public function handle(EventPhotographer $enrollment): void
    {
        DB::transaction(function () use ($enrollment): void {
            $event = Event::query()->with('rules')->lockForUpdate()->findOrFail($enrollment->event_id);
            $enrollment = EventPhotographer::query()->findOrFail($enrollment->id);

            if ($enrollment->status === EnrollmentStatus::Rejected) {
                throw ValidationException::withMessages(['enrollment' => __('The organizer did not approve your enrollment in this event.')]);
            }

            if (! $event->isOpenForEnrollment()) {
                throw ValidationException::withMessages(['enrollment' => __('Enrollment for this event is closed.')]);
            }

            if ($enrollment->photos_count > 0) {
                throw ValidationException::withMessages(['enrollment' => __('You already uploaded photos to this event.')]);
            }

            $enrollment->delete();
        });
    }
}
