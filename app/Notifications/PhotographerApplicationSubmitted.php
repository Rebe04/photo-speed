<?php

namespace App\Notifications;

use App\Models\PhotographerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso a los admins de una postulación de fotógrafo nueva o reenviada.
 */
class PhotographerApplicationSubmitted extends Notification implements ShouldQueueAfterCommit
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
            ->subject(__('New photographer application'))
            ->line(__(':name wants to sell their photos as :display_name.', [
                'name' => $this->profile->user->name,
                'display_name' => $this->profile->display_name,
            ]))
            ->action(__('Review application'), route('admin.verifications.index'));
    }
}
