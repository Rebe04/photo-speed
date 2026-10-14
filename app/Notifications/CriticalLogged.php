<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de un `critical` del log (NotifyCriticalLog, tarea 1.20). En la cola,
 * pero no después del commit: muchos se registran en una transacción que
 * después se revierte, y el aviso tiene que salir igual.
 */
class CriticalLogged extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $context
     */
    public function __construct(
        public readonly string $level,
        public readonly string $message,
        public readonly array $context,
        public readonly string $loggedAt,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->error()
            ->subject(__('Alert in :app: :message', ['app' => config('app.name'), 'message' => $this->message]))
            ->line(__('The application logged a :level message at :time:', ['level' => $this->level, 'time' => $this->loggedAt]))
            ->line($this->message);

        foreach ($this->context as $key => $value) {
            $mail->line("{$key}: {$value}");
        }

        return $mail->line(__('The same message is not sent again for :minutes minutes. Every occurrence stays in the log.', [
            'minutes' => config('photospeed.alert_throttle_minutes'),
        ]));
    }
}
