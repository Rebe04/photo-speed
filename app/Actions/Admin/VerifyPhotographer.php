<?php

namespace App\Actions\Admin;

use App\Models\PhotographerProfile;
use App\Notifications\PhotographerVerified;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marca al fotógrafo como verificado. Se verifica la identidad junto con la
 * cuenta de pago, así que ambas deben existir. Desde aquí su documento
 * queda fijo.
 */
class VerifyPhotographer
{
    public function handle(PhotographerProfile $profile): void
    {
        DB::transaction(function () use ($profile): void {
            $profile = PhotographerProfile::query()->lockForUpdate()->findOrFail($profile->id);

            if ($profile->isVerified()) {
                return;
            }

            if (! self::isReady($profile)) {
                throw ValidationException::withMessages([
                    'photographer' => __('This photographer needs an identity document and a payout account before being verified.'),
                ]);
            }

            $profile->verified_at = now();
            $profile->save();

            $profile->user->notify(new PhotographerVerified);
        });
    }

    public static function isReady(PhotographerProfile $profile): bool
    {
        return $profile->user->hasIdentityDocument() && $profile->user->payoutAccount !== null;
    }
}
