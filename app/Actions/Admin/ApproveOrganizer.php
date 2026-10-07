<?php

namespace App\Actions\Admin;

use App\Enums\OrganizerProfileStatus;
use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Notifications\OrganizerRequestApproved;
use Illuminate\Support\Facades\DB;

/**
 * Aprueba la solicitud: el perfil queda verificado y el usuario recibe el
 * rol `organizer`.
 */
class ApproveOrganizer
{
    public function handle(OrganizerProfile $profile): void
    {
        DB::transaction(function () use ($profile): void {
            // Dos admins pueden resolver la misma solicitud a la vez: solo
            // cuenta la primera.
            $profile = OrganizerProfile::query()->lockForUpdate()->findOrFail($profile->id);

            if (! $profile->isPending()) {
                return;
            }

            $profile->status = OrganizerProfileStatus::Approved;
            $profile->rejection_reason = null;
            $profile->verified_at = now();
            $profile->save();

            $profile->user->assignRole(Role::Organizer);
            $profile->user->notify(new OrganizerRequestApproved($profile));
        });
    }
}
