<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al organizador de que la subida de su evento cerró y las ventas
 * manuales siguen sin abrir (§3.1, 1.33): mientras no las abra, nadie
 * compra fotos sueltas. Sale una vez por evento (RemindSalesOpening).
 */
class SalesNotOpened extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Event $event) {}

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
            ->subject(__('The sales of :event are still closed', ['event' => $this->event->name]))
            ->line(__('The photo upload of :event already closed, but you have not opened the sales. Until you do, nobody can buy single photos.', ['event' => $this->event->name]))
            ->action(__('Open the sales'), route('organizer.events.rules.edit', $this->event));
    }
}
