<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\LoginLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * El enlace para entrar sin contraseña que se pidió en /entrar-con-correo
 * (§4.3, tarea 1.16).
 */
class LoginLinkNotice extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your link to sign in'))
            ->line(__('Use this button to sign in to your account and see your purchases. It works once, for :minutes minutes.', [
                'minutes' => (int) config('photospeed.login_link_minutes'),
            ]))
            ->action(__('Sign in'), LoginLink::requested($notifiable))
            ->line(__('If you did not ask for it, ignore this email: nobody can sign in without the link.'));
    }
}
