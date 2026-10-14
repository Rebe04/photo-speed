<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Photo;
use App\Models\User;
use App\Support\PhotoAccess;
use Illuminate\Auth\Access\Response;

/**
 * El original de una foto lo descarga solo quien la compró, suelta o en un
 * paquete (fórmula de acceso, §7, tarea 1.16). Para los demás no existe.
 * Ocultar una foto por un reclamo, y volver a mostrarla, es del admin
 * (1.19b).
 */
class PhotoPolicy
{
    public function download(User $user, Photo $photo): Response
    {
        return PhotoAccess::forBuyer($user, $photo->event_id)->whereKey($photo->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function hide(User $user): bool
    {
        return $user->hasRole(Role::Admin);
    }
}
