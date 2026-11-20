<?php

namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al fotógrafo inscrito de que el superadmin cambió el modo del
 * evento ya publicado (docs/ESPECIFICACION.md §3.6, tarea 1.28): mientras
 * no acepte las condiciones nuevas, no sube fotos.
 */
class SponsoredModeChanged extends Notification implements ShouldQueueAfterCommit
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
            ->subject(__('New conditions in :event', ['event' => $this->event->name]))
            ->line($this->event->sponsored
                ? __('The organizer of :event will pay for the photos of all the competitors: they download them for free, and you charge the organizer directly, outside the platform.', ['event' => $this->event->name])
                : __(':event is no longer sponsored: the competitors buy their photos and you earn from your sales, as in any event.', ['event' => $this->event->name]))
            ->line(__('Accept the new conditions on the event page to upload photos.'))
            ->action(__('See the event'), route('photographer.events.show', $this->event));
    }
}
