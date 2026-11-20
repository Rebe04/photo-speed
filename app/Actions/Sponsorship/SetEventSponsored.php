<?php

namespace App\Actions\Sponsorship;

use App\Enums\EnrollmentStatus;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use App\Notifications\SponsoredModeChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * El superadmin activa o quita el modo patrocinado de un evento
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28).
 *
 * Se decide en borrador, con el organizador y los fotógrafos de acuerdo,
 * y al publicar queda fijo. Solo en un caso raro el superadmin lo cambia ya
 * publicado: mientras no haya fotos subidas y antes de que empiece el
 * evento. Los fotógrafos inscritos reciben un correo y no suben fotos hasta
 * aceptar las condiciones nuevas.
 */
class SetEventSponsored
{
    /**
     * @throws ValidationException si el modo ya no puede cambiar.
     */
    public function handle(Event $event, bool $sponsored, User $admin): Event
    {
        return DB::transaction(function () use ($event, $sponsored, $admin): Event {
            // Bloqueado como al confirmar una foto: ninguna entra mientras cambia.
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->sponsored === $sponsored) {
                return $event;
            }

            $reason = $event->sponsoredLockedReason();

            if ($reason !== null) {
                throw ValidationException::withMessages(['sponsored' => $reason]);
            }

            $event->forceFill(['sponsored' => $sponsored])->save();

            if (! $event->isDraft()) {
                $event->enrollments()
                    ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
                    ->where('user_id', '!=', $event->organizer_id)
                    ->with('photographer')
                    ->get()
                    ->each(fn (EventPhotographer $enrollment) => $enrollment->photographer->notify(new SponsoredModeChanged($event)));
            }

            Log::notice($sponsored ? 'Event set as sponsored.' : 'Event set as not sponsored.', [
                'admin_id' => $admin->id,
                'event' => $event->id,
                'status' => $event->status->value,
            ]);

            return $event;
        });
    }
}
