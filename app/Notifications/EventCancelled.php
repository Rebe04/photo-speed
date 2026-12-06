<?php

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al fotógrafo inscrito (aprobado o pendiente) de que el organizador
 * canceló el evento y el superadmin lo sacó de la plataforma (1.41). Lleva
 * el nombre y la fecha, no el evento: puede que ya no exista cuando la cola
 * mande el correo.
 */
class EventCancelled extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public readonly string $eventName,
        public readonly CarbonImmutable $eventDate,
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
        return (new MailMessage)
            ->subject(__(':event was cancelled', ['event' => $this->eventName]))
            ->line(__('The organizer cancelled :event, planned for :date. You no longer need to photograph it.', [
                'event' => $this->eventName,
                'date' => $this->eventDate->translatedFormat('j \d\e F \d\e Y'),
            ]))
            ->line(__('If you already uploaded photos, your sales so far still count for you.'))
            ->action(__('See other events'), route('photographer.events.index'));
    }
}
