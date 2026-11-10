<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * El correo para verificar la cuenta, el mismo de Laravel pero en la cola:
 * enviado en el request, un SMTP que no responde dejaba colgado el registro
 * hasta el 504 de nginx (tarea 1.20).
 */
class QueuedVerifyEmail extends VerifyEmail implements ShouldQueueAfterCommit
{
    use Queueable;
}
