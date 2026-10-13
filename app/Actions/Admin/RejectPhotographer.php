<?php

namespace App\Actions\Admin;

use App\Models\PhotographerProfile;
use App\Notifications\PhotographerApplicationRejected;
use Illuminate\Support\Facades\DB;

/**
 * Rechaza la postulación del fotógrafo con un motivo que le llega al
 * correo (§2.2, tarea 1.3b). Sale de la cola: corrige sus datos y la envía
 * de nuevo. Conserva el rol, pero sin verificar no se inscribe a eventos.
 */
class RejectPhotographer
{
    public function handle(PhotographerProfile $profile, string $reason): void
    {
        DB::transaction(function () use ($profile, $reason): void {
            $profile = PhotographerProfile::query()->lockForUpdate()->findOrFail($profile->id);

            if (! $profile->isSubmitted()) {
                return;
            }

            $profile->submitted_at = null;
            $profile->rejection_reason = $reason;
            $profile->save();

            $profile->user->notify(new PhotographerApplicationRejected($profile));
        });
    }
}
