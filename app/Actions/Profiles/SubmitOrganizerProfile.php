<?php

namespace App\Actions\Profiles;

use App\Enums\DocumentType;
use App\Enums\OrganizerProfileStatus;
use App\Enums\Role;
use App\Models\OrganizerProfile;
use App\Models\User;
use App\Notifications\OrganizerRequestSubmitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Envía la solicitud para ser organizador o, si ya fue aprobada, actualiza
 * el perfil.
 *
 * - Sin solicitud, o con una rechazada: queda `pending` y se avisa a los admins.
 * - Pendiente: se corrigen los datos sin volver a avisar.
 * - Aprobada: solo cambia el nombre de la organización. El NIT queda fijo,
 *   como el documento (User::identityIsLocked()).
 *
 * Mientras no esté aprobada, cada envío guarda la versión de los términos
 * para organizadores que aceptó (OrganizerProfileUpdateRequest).
 */
class SubmitOrganizerProfile
{
    public function __construct(private readonly UpdateUserIdentity $updateIdentity) {}

    /**
     * @param  array{organization_name: string, nit: string|null}  $data
     * @param  array{phone: string, document_type: DocumentType|null, document_number: string|null}  $identity
     */
    public function handle(User $user, array $data, array $identity): OrganizerProfile
    {
        return DB::transaction(function () use ($user, $data, $identity): OrganizerProfile {
            $this->updateIdentity->handle($user, $identity);

            $profile = $user->organizerProfile()->lockForUpdate()->first() ?? new OrganizerProfile;
            $profile->user_id = $user->id;
            $profile->organization_name = $data['organization_name'];

            if ($profile->isApproved()) {
                $profile->save();

                return $profile;
            }

            $isNewSubmission = ! $profile->exists || $profile->status === OrganizerProfileStatus::Rejected;

            $profile->nit = $data['nit'];
            $profile->status = OrganizerProfileStatus::Pending;
            $profile->rejection_reason = null;
            // Cada envío acepta los términos para organizadores vigentes (1.19).
            $profile->terms_version = (string) config('photospeed.terms_version');
            $profile->terms_accepted_at = now();
            $profile->save();

            if ($isNewSubmission) {
                Notification::send(
                    User::role(Role::Admin)->whereKeyNot($user->id)->get(),
                    new OrganizerRequestSubmitted($profile),
                );
            }

            return $profile;
        });
    }
}
