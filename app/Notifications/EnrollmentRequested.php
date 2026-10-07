<?php

namespace App\Notifications;

use App\Models\EventPhotographer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al organizador de una solicitud nueva en un evento con aprobación.
 */
class EnrollmentRequested extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly EventPhotographer $enrollment) {}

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

        return (new MailMessage)
            ->subject(__('New photographer for :event', ['event' => $event->name]))
            ->line(__(':name wants to photograph :event.', [
                'name' => $this->enrollment->photographer->photographerProfile->display_name ?? $this->enrollment->photographer->name,
                'event' => $event->name,
            ]))
            ->action(__('Review photographers'), route('organizer.events.photographers.index', $event));
    }
}
