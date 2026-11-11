<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * El admin deshabilitó la cuenta (tarea 1.25): no puede entrar. Lleva el
 * motivo y a dónde escribir.
 */
class AccountDisabled extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly string $reason) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $support = config('photospeed.legal.email');

        $mail = (new MailMessage)
            ->subject(__('Your account was disabled'))
            ->line(__('We disabled your :app account. You will not be able to sign in while it stays disabled.', ['app' => config('app.name')]))
            ->line(__('Reason: :reason', ['reason' => $this->reason]));

        return filled($support)
            ? $mail->line(__('If you think this is a mistake, write to us at :email.', ['email' => $support]))
            : $mail->line(__('If you think this is a mistake, reply to this email.'));
    }
}
