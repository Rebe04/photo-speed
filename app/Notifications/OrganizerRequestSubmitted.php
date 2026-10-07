<?php

namespace App\Notifications;

use App\Models\OrganizerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso a los admins de una solicitud de organizador nueva o reenviada.
 */
class OrganizerRequestSubmitted extends Notification implements ShouldQueueAfterCommit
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
            ->subject(__('New organizer request'))
            ->line(__(':name wants to organize events as :organization.', [
                'name' => $this->profile->user->name,
                'organization' => $this->profile->organization_name,
            ]))
            ->action(__('Review request'), route('admin.verifications.index'));
    }
}
