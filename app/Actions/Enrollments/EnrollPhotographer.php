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
 * Si el evento tiene un compartido máximo (§3.5, 1.27b), el fotógrafo lo
 * acepta al inscribirse y queda guardado cuál aceptó. En el evento
 * patrocinado (§3.6, 1.28) acepta que cobra por fuera, con el organizador.
 *
 * El evento se bloquea mientras tanto, para que dos fotógrafos no ocupen el
 * mismo cupo.
 */
class EnrollPhotographer
{
    /**
     * @throws ValidationException si no se puede inscribir.
     */
    public function handle(Event $event, User $photographer, bool $acceptedGuidelines, bool $acceptedSharedDiscount = false, bool $acceptedSponsored = false): EventPhotographer
    {
        return DB::transaction(function () use ($event, $photographer, $acceptedGuidelines, $acceptedSharedDiscount, $acceptedSponsored): EventPhotographer {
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

            $ownEvent = $event->organizer_id === $photographer->id;
            $sharedDiscount = $rules->max_shared_discount_bps;

            // En su propio evento lo fijó él.
            if ($sharedDiscount !== null && ! $ownEvent && ! $acceptedSharedDiscount) {
                throw ValidationException::withMessages([
                    'accept_shared_discount' => __('Accept the shared discount of the event to enroll.'),
                ]);
            }

            // En el evento patrocinado cobra por fuera, con el organizador (§3.6, 1.28).
            if ($event->sponsored && ! $ownEvent && ! $acceptedSponsored) {
                throw ValidationException::withMessages([
                    'accept_sponsored' => __('Accept the conditions of the sponsored event to enroll.'),
                ]);
            }

            $approved = $ownEvent || $rules->enrollment_mode === EnrollmentMode::Open;

            if ($approved && $event->photographerSpotsLeft() === 0) {
                throw ValidationException::withMessages(['enrollment' => __('This event has no photographer spots left.')]);
            }

            $enrollment = new EventPhotographer;
            $enrollment->event_id = $event->id;
            $enrollment->user_id = $photographer->id;
            $enrollment->status = $approved ? EnrollmentStatus::Approved : EnrollmentStatus::Pending;
            $enrollment->guidelines_accepted_at = $hasGuidelines ? now() : null;
            $enrollment->shared_discount_bps = $sharedDiscount;
            $enrollment->shared_discount_accepted_at = $sharedDiscount === null ? null : now();
            $enrollment->accepted_sponsored = $event->sponsored;
            $enrollment->sponsored_accepted_at = $event->sponsored ? now() : null;
            $enrollment->decided_at = $approved ? now() : null;
            $enrollment->save();

            if (! $approved) {
                $event->organizer->notify(new EnrollmentRequested($enrollment));
            }

            return $enrollment;
        });
    }
}
