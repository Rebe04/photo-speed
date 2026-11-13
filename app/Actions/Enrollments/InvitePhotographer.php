<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Notifications\EnrollmentApproved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El superadmin invita a un fotógrafo verificado a su evento (§4.2): queda
 * aprobado de una vez, aunque las inscripciones ya cerraron, y le llega el
 * correo de aprobado. Así un evento de hoy tiene quién lo fotografíe sin
 * abrir las inscripciones el mismo día: el invitado no se retira ni lo
 * retiran después de subir fotos, porque las inscripciones siguen cerradas.
 *
 * Respeta el cupo, y el evento se bloquea como al inscribirse.
 */
class InvitePhotographer
{
    /**
     * @throws ValidationException si no se puede invitar.
     */
    public function handle(Event $event, string $email): EventPhotographer
    {
        return DB::transaction(function () use ($event, $email): EventPhotographer {
            $event = Event::query()->with('rules')->lockForUpdate()->findOrFail($event->id);

            if (! in_array($event->status, [EventStatus::Published, EventStatus::Selling], true)) {
                throw ValidationException::withMessages(['email' => __('Publish the event before inviting photographers.')]);
            }

            $photographer = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

            if ($photographer === null || ! $photographer->isVerifiedPhotographer()) {
                throw ValidationException::withMessages(['email' => __('There is no verified photographer with that email.')]);
            }

            $enrollment = $event->enrollments()->where('user_id', $photographer->id)->first();

            if ($enrollment?->isApproved()) {
                throw ValidationException::withMessages(['email' => __('That photographer is already in the event.')]);
            }

            if ($event->photographerSpotsLeft() === 0) {
                throw ValidationException::withMessages(['email' => __('This event has no photographer spots left.')]);
            }

            // Una solicitud pendiente o rechazada pasa a aprobada.
            $enrollment ??= new EventPhotographer;
            $enrollment->event_id = $event->id;
            $enrollment->user_id = $photographer->id;
            $enrollment->status = EnrollmentStatus::Approved;
            $enrollment->rejection_reason = null;
            $enrollment->decided_at = now();
            $enrollment->save();

            $photographer->notify(new EnrollmentApproved($enrollment));

            Log::notice('Super admin invited a photographer.', ['event_id' => $event->id, 'user_id' => $photographer->id]);

            return $enrollment;
        });
    }
}
