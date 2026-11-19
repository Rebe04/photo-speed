<?php

namespace App\Actions\Enrollments;

use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El fotógrafo inscrito acepta el compartido del evento máximo que el
 * organizador activó o subió (docs/ESPECIFICACION.md §3.5, tarea 1.27b):
 * vuelve a subir fotos, y el compartido del evento puede llegar a ese
 * máximo con sus fotos. Queda guardado cuál aceptó y cuándo.
 */
class AcceptSharedDiscount
{
    /**
     * @throws ValidationException si el evento no tiene compartido.
     */
    public function handle(Event $event, User $photographer): EventPhotographer
    {
        return DB::transaction(function () use ($event, $photographer): EventPhotographer {
            $enrollment = EventPhotographer::query()
                ->where('event_id', $event->id)
                ->where('user_id', $photographer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $max = $event->rules()->value('max_shared_discount_bps');

            if ($max === null) {
                throw ValidationException::withMessages(['shared_discount' => __('This event has no shared discount.')]);
            }

            $enrollment->forceFill([
                'shared_discount_bps' => (int) $max,
                'shared_discount_accepted_at' => now(),
            ])->save();

            return $enrollment;
        });
    }
}
