<?php

namespace App\Notifications;

use App\Models\OrganizerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizerRequestApproved extends Notification implements ShouldQueueAfterCommit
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
            ->subject(__('You can now organize events'))
            ->line(__('Your request to organize events as :organization was approved.', [
                'organization' => $this->profile->organization_name,
            ]))
            ->line(__('Register the account where you will receive your share of the sales.'))
            ->action(__('Register payout account'), route('payout-account.edit'));
    }
}
