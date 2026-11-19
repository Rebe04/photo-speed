<?php

namespace App\Notifications;

use App\Models\Event;
use App\Support\Percent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al fotógrafo inscrito de que el organizador activó o subió el
 * compartido del evento máximo (docs/ESPECIFICACION.md §3.5, tarea 1.27b):
 * mientras no lo acepte, no sube fotos.
 */
class SharedDiscountRaised extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Event $event, public readonly int $maxBps) {}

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
            ->subject(__('New discount rule in :event', ['event' => $this->event->name]))
            ->line(__('The organizer of :event set a shared discount of up to :max: their coupons can lower the price of your photos up to that, and you and the organizer share the discount in proportion to what each earns. The platform share does not change.', [
                'event' => $this->event->name,
                'max' => Percent::format($this->maxBps),
            ]))
            ->line(__('Accept it on the event page to keep uploading photos.'))
            ->action(__('See the event'), route('photographer.events.show', $this->event));
    }
}
