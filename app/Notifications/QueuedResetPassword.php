<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * El correo para restablecer la contraseña, el mismo de Laravel pero en la
 * cola, para que un SMTP lento no cuelgue el request (tarea 1.20).
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueueAfterCommit
{
    use Queueable;
}
