<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * El admin volvió a habilitar la cuenta (tarea 1.25).
 */
class AccountEnabled extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your account is enabled again'))
            ->line(__('We enabled your :app account again. You can sign in as always.', ['app' => config('app.name')]))
            ->action(__('Sign in'), route('login'));
    }
}
