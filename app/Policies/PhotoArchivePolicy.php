<?php

namespace App\Policies;

use App\Models\PhotoArchive;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * El ZIP de fotos compradas (tarea 2.11) solo lo baja quien lo pidió; a los
 * demás se les responde que no existe, como a una foto ajena.
 */
class PhotoArchivePolicy
{
    public function download(User $user, PhotoArchive $archive): Response
    {
        return $archive->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
