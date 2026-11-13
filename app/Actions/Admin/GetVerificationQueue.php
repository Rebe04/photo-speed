<?php

namespace App\Actions\Admin;

use App\Enums\OrganizerProfileStatus;
use App\Models\OrganizerProfile;
use App\Models\PhotographerProfile;
use App\Models\User;

/**
 * Props de resources/js/pages/admin/verifications.tsx: solicitudes de
 * organizador pendientes y postulaciones de fotógrafo enviadas a revisión
 * (1.3b), las más antiguas primero.
 *
 * El admin ve el documento completo (lo necesita para verificar), pero la
 * cuenta de pago llega enmascarada.
 */
class GetVerificationQueue
{
    /**
     * @return array{
     *     organizers: list<array<string, mixed>>,
     *     photographers: list<array<string, mixed>>,
     * }
     */
    public function handle(User $admin): array
    {
        // El superadmin también ve y aprueba lo suyo (§2.2).
        $onlyOthers = ! $admin->isSuperAdmin();

        $organizers = OrganizerProfile::query()
            ->with('user')
            ->where('status', OrganizerProfileStatus::Pending)
            ->when($onlyOthers, fn ($query) => $query->where('user_id', '!=', $admin->id))
            ->oldest('updated_at')
            ->get()
            ->map(fn (OrganizerProfile $profile): array => [
                'id' => $profile->id,
                'organizationName' => $profile->organization_name,
                'nit' => $profile->nit,
                'submittedAt' => $profile->updated_at?->toIso8601String(),
                'user' => $this->user($profile->user),
            ]);

        $photographers = PhotographerProfile::query()
            ->with('user.payoutAccount')
            ->whereNull('verified_at')
            ->whereNotNull('submitted_at')
            ->when($onlyOthers, fn ($query) => $query->where('user_id', '!=', $admin->id))
            ->oldest('submitted_at')
            ->get()
            ->map(fn (PhotographerProfile $profile): array => [
                'id' => $profile->id,
                'displayName' => $profile->display_name,
                'city' => $profile->city,
                'instagram' => $profile->instagram,
                'submittedAt' => $profile->submitted_at?->toIso8601String(),
                'user' => $this->user($profile->user),
                'payoutAccount' => $profile->user->payoutAccount?->summary(),
                'ready' => VerifyPhotographer::isReady($profile),
            ]);

        return [
            'organizers' => array_values($organizers->all()),
            'photographers' => array_values($photographers->all()),
        ];
    }

    /**
     * @return array{name: string, email: string, phone: string|null, document: string|null}
     */
    private function user(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'document' => $user->hasIdentityDocument()
                ? $user->document_type->label().' '.$user->document_number
                : null,
        ];
    }
}
