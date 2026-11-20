<?php

namespace App\Actions\Enrollments;

use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * El fotógrafo inscrito acepta el modo del evento que cambió el superadmin
 * después de publicarlo (docs/ESPECIFICACION.md §3.6, tarea 1.28): en el
 * patrocinado cobra por fuera, con el organizador; en el normal, por sus
 * ventas. Vuelve a subir fotos, y queda guardado cuál aceptó y cuándo.
 */
class AcceptSponsoredTerms
{
    public function handle(Event $event, User $photographer): EventPhotographer
    {
        return DB::transaction(function () use ($event, $photographer): EventPhotographer {
            $enrollment = EventPhotographer::query()
                ->where('event_id', $event->id)
                ->where('user_id', $photographer->id)
                ->lockForUpdate()
                ->firstOrFail();

            $enrollment->forceFill([
                'accepted_sponsored' => (bool) $event->newQuery()->whereKey($event->id)->value('sponsored'),
                'sponsored_accepted_at' => now(),
            ])->save();

            return $enrollment;
        });
    }
}
