<?php

namespace App\Notifications;

use App\Models\EventPhotographer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al fotógrafo de que el organizador rechazó su solicitud o, si ya
 * estaba aprobado (`removed`), lo retiró del evento.
 */
class EnrollmentRejected extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public readonly EventPhotographer $enrollment,
        public readonly bool $removed = false,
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
        $event = $this->enrollment->event;

        $message = (new MailMessage)
            ->subject($this->removed
                ? __('You are no longer photographing :event', ['event' => $event->name])
                : __('Your request for :event was not approved', ['event' => $event->name]))
            ->line($this->removed
                ? __('The organizer removed you from the photographers of :event.', ['event' => $event->name])
                : __('The organizer of :event did not approve your request.', ['event' => $event->name]));

        if (filled($this->enrollment->rejection_reason)) {
            $message->line(__('Reason: :reason', ['reason' => $this->enrollment->rejection_reason]));
        }

        return $message->action(__('See other events'), route('photographer.events.index'));
    }
}
