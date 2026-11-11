<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Notifications\LoginLinkNotice;
use Illuminate\Support\Str;

/**
 * Envía el enlace para entrar sin contraseña (§4.3, tarea 1.16) al correo de
 * una cuenta. Si no hay cuenta con ese correo no envía nada, y quien lo pidió
 * ve lo mismo: la página no dice qué correos tienen cuenta.
 */
class SendLoginLink
{
    public function handle(string $email): void
    {
        // El registro no pasa el correo a minúsculas.
        $user = User::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first();

        // A una cuenta deshabilitada (1.25) no se le envía: no podría entrar.
        if ($user !== null && ! $user->isDisabled()) {
            $user->notify(new LoginLinkNotice);
        }
    }
}
