<?php

namespace App\Actions\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Notifications\EnrollmentRejected;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El organizador rechaza una solicitud pendiente o retira a un fotógrafo ya
 * aprobado, con un motivo opcional. Solo mientras las inscripciones sigan
 * abiertas: después, el fotógrafo ya cuenta con su lugar para el evento.
 *
 * La excepción es el superadmin (§4.2): retira a un aprobado aunque las
 * inscripciones cerraron, con motivo, y queda en el log con las fotos que
 * ya había subido. Esas fotos siguen a la venta; no sube más.
 */
class RejectEnrollment
{
    /**
     * @throws ValidationException si las inscripciones cerraron.
     */
    public function handle(EventPhotographer $enrollment, ?string $reason, ?User $by = null): EventPhotographer
    {
        return DB::transaction(function () use ($enrollment, $reason, $by): EventPhotographer {
            $event = Event::query()->with('rules')->lockForUpdate()->findOrFail($enrollment->event_id);
            $enrollment = EventPhotographer::query()->findOrFail($enrollment->id);

            if ($enrollment->status === EnrollmentStatus::Rejected) {
                return $enrollment;
            }

            $wasApproved = $enrollment->isApproved();
            $afterClose = ! $event->isOpenForEnrollment();

            if ($afterClose && ! ($wasApproved && $by?->isSuperAdmin() && filled($reason))) {
                throw ValidationException::withMessages(['enrollment' => __('Enrollment for this event is closed.')]);
            }

            $enrollment->status = EnrollmentStatus::Rejected;
            $enrollment->rejection_reason = $reason;
            $enrollment->decided_at = now();
            $enrollment->save();

            $enrollment->photographer->notify(new EnrollmentRejected($enrollment, removed: $wasApproved));

            if ($afterClose) {
                Log::notice('Super admin removed a photographer after enrollment closed.', [
                    'admin_id' => $by->id,
                    'event_id' => $event->id,
                    'user_id' => $enrollment->user_id,
                    'photos_count' => $enrollment->photos_count,
                    'reason' => $reason,
                ]);
            }

            return $enrollment;
        });
    }
}
