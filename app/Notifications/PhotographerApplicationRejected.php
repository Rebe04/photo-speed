<?php

namespace App\Notifications;

use App\Models\PhotographerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PhotographerApplicationRejected extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly PhotographerProfile $profile) {}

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
            ->subject(__('Your photographer application was not approved'))
            ->line(__('We reviewed your application to sell your photos and could not verify it.'))
            ->line(__('Reason: :reason', ['reason' => $this->profile->rejection_reason]))
            ->line(__('You can correct your details and send the application again.'))
            ->action(__('Review my application'), route('photographer-profile.edit'));
    }
}
