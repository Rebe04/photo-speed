<?php

namespace App\Actions\Profiles;

use App\Enums\DocumentType;
use App\Models\User;

/**
 * Teléfono y documento del usuario. El documento solo cambia mientras la
 * identidad no esté bloqueada (User::identityIsLocked()).
 */
class UpdateUserIdentity
{
    /**
     * @param  array{phone: string, document_type: DocumentType|null, document_number: string|null}  $data
     */
    public function handle(User $user, array $data): void
    {
        $user->phone = $data['phone'];

        if (! $user->identityIsLocked() && $data['document_type'] !== null && $data['document_number'] !== null) {
            $user->document_type = $data['document_type'];
            $user->document_number = $data['document_number'];
        }

        $user->save();
    }
}
