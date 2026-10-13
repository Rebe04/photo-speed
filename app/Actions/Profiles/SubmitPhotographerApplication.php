<?php

namespace App\Actions\Profiles;

use App\Enums\Role;
use App\Models\PhotographerProfile;
use App\Models\User;
use App\Notifications\PhotographerApplicationSubmitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Envía la postulación del fotógrafo a revisión (§2.2, tarea 1.3b): con su
 * perfil, su documento y su cuenta de pago, queda en la cola del admin y se
 * avisa a los admins. Una rechazada se puede enviar de nuevo; una que ya
 * está en revisión o verificada no cambia.
 */
class SubmitPhotographerApplication
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $profile = PhotographerProfile::query()->whereBelongsTo($user)->lockForUpdate()->first();

            if ($profile === null || ! $profile->isReady()) {
                throw ValidationException::withMessages([
                    'application' => __('Complete your profile, your identity document and your payout account before sending your application.'),
                ]);
            }

            if ($profile->isVerified() || $profile->isSubmitted()) {
                return;
            }

            $profile->submitted_at = now();
            $profile->rejection_reason = null;
            $profile->save();

            Notification::send(
                User::role(Role::Admin)->whereKeyNot($user->id)->get(),
                new PhotographerApplicationSubmitted($profile),
            );
        });
    }
}
