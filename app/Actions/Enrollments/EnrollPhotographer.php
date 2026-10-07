<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentMode;
use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Notifications\EnrollmentRequested;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inscribe a un fotógrafo verificado en un evento (docs/ESPECIFICACION.md
 * §4.2). En modo `open` queda aprobado si hay cupo; en `approval` queda
 * pendiente y se avisa al organizador. La inscripción del organizador en su
 * propio evento se aprueba sola: nadie revisa su propia solicitud.
 *
 * El evento se bloquea mientras tanto, para que dos fotógrafos no ocupen el
 * mismo cupo.
 */
class EnrollPhotographer
{
    /**
     * @throws ValidationException si no se puede inscribir.
     */
    public function handle(Event $event, User $photographer, bool $acceptedGuidelines): EventPhotographer
    {
        return DB::transaction(function () use ($event, $photographer, $acceptedGuidelines): EventPhotographer {
            $event = Event::query()->with('rules')->lockForUpdate()->findOrFail($event->id);

            if (! $photographer->isVerifiedPhotographer()) {
                throw ValidationException::withMessages([
                    'enrollment' => __('Only verified photographers can enroll in events.'),
                ]);
            }

            if (! $event->isOpenForEnrollment()) {
                throw ValidationException::withMessages(['enrollment' => __('Enrollment for this event is closed.')]);
            }

            $existing = $event->enrollments()->where('user_id', $photographer->id)->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'enrollment' => $existing->status === EnrollmentStatus::Rejected
                        ? __('The organizer did not approve your enrollment in this event.')
                        : __('You are already enrolled in this event.'),
                ]);
            }

            $rules = $event->rules;
            assert($rules !== null);
            $hasGuidelines = filled($rules->guidelines);

            if ($hasGuidelines && ! $acceptedGuidelines) {
                throw ValidationException::withMessages([
                    'accept_guidelines' => __('Accept the event guidelines to enroll.'),
                ]);
            }

            $approved = $event->organizer_id === $photographer->id
                || $rules->enrollment_mode === EnrollmentMode::Open;

            if ($approved && $event->photographerSpotsLeft() === 0) {
                throw ValidationException::withMessages(['enrollment' => __('This event has no photographer spots left.')]);
            }

            $enrollment = new EventPhotographer;
            $enrollment->event_id = $event->id;
            $enrollment->user_id = $photographer->id;
            $enrollment->status = $approved ? EnrollmentStatus::Approved : EnrollmentStatus::Pending;
            $enrollment->guidelines_accepted_at = $hasGuidelines ? now() : null;
            $enrollment->decided_at = $approved ? now() : null;
            $enrollment->save();

            if (! $approved) {
                $event->organizer->notify(new EnrollmentRequested($enrollment));
            }

            return $enrollment;
        });
    }
}
