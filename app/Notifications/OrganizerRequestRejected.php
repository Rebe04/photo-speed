<?php

namespace App\Notifications;

use App\Models\OrganizerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizerRequestRejected extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly OrganizerProfile $profile) {}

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
            ->subject(__('Your organizer request was not approved'))
            ->line(__('We reviewed your request to organize events as :organization and could not approve it.', [
                'organization' => $this->profile->organization_name,
            ]))
            ->line(__('Reason: :reason', ['reason' => $this->profile->rejection_reason]))
            ->line(__('You can correct your details and send the request again.'))
            ->action(__('Review my request'), route('organizer-profile.edit'));
    }
}
