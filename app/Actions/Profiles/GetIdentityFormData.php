<?php

namespace App\Actions\Profiles;

use App\Models\User;

/**
 * Teléfono y documento para los formularios de perfil. Solo van a la página
 * del propio usuario: el modelo los oculta de las props compartidas.
 */
class GetIdentityFormData
{
    /**
     * @return array{phone: string|null, documentType: string|null, documentNumber: string|null, locked: bool}
     */
    public function handle(User $user): array
    {
        return [
            'phone' => $user->phone,
            'documentType' => $user->document_type?->value,
            'documentNumber' => $user->document_number,
            'locked' => $user->identityIsLocked(),
        ];
    }
}
