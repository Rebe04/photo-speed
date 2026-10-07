<?php

namespace App\Actions\Admin;

use App\Enums\OrganizerProfileStatus;
use App\Models\OrganizerProfile;
use App\Notifications\OrganizerRequestRejected;
use Illuminate\Support\Facades\DB;

/**
 * Rechaza la solicitud con un motivo que le llega al usuario. Puede corregir
 * sus datos y enviarla de nuevo.
 */
class RejectOrganizer
{
    public function handle(OrganizerProfile $profile, string $reason): void
    {
        DB::transaction(function () use ($profile, $reason): void {
            $profile = OrganizerProfile::query()->lockForUpdate()->findOrFail($profile->id);

            if (! $profile->isPending()) {
                return;
            }

            $profile->status = OrganizerProfileStatus::Rejected;
            $profile->rejection_reason = $reason;
            $profile->save();

            $profile->user->notify(new OrganizerRequestRejected($profile));
        });
    }
}
