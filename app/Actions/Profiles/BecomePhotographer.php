<?php

namespace App\Actions\Profiles;

use App\Enums\Role;
use App\Models\User;

/**
 * Da el rol de fotógrafo a una cuenta que ya existe, como al registrarse con
 * «Soy fotógrafo» (docs/ESPECIFICACION.md §2.1 y §2.2, tarea 1.3b), y guarda
 * la versión de los términos para fotógrafos que aceptó. Para inscribirse a
 * eventos le falta la verificación: completa su postulación y la envía a
 * revisión (SubmitPhotographerApplication).
 */
class BecomePhotographer
{
    public function handle(User $user): void
    {
        $user->forceFill([
            'photographer_terms_version' => (string) config('photospeed.terms_version'),
            'photographer_terms_accepted_at' => now(),
        ])->save();

        $user->assignRole(Role::Athlete, Role::Photographer);
    }
}
