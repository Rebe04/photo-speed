<?php

namespace App\Notifications;

use App\Models\EventPhotographer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EnrollmentApproved extends Notification implements ShouldQueueAfterCommit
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
            ->subject(__('You are in: :event', ['event' => $event->name]))
            ->line(__('The organizer approved you to photograph :event.', ['event' => $event->name]))
            ->line(__('Review the event guidelines before the race.'))
            ->action(__('View event'), route('photographer.events.show', $event));
    }
}
