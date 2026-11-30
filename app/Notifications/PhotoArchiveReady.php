<?php

namespace App\Notifications;

use App\Models\PhotoArchive;
use App\Models\User;
use App\Support\LoginLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al comprador, cuando el ZIP con sus fotos del evento está listo (§4.3,
 * tarea 2.11): el enlace a «Mis compras», que inicia sesión sin contraseña.
 */
class PhotoArchiveReady extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly PhotoArchive $archive) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $event = $this->archive->event;

        return (new MailMessage)
            ->subject(__('Your photos from :event are ready in a ZIP', ['event' => $event->name]))
            ->line(trans_choice('We put the :count photo you bought in :event in a ZIP file.|We put the :count photos you bought in :event in a single ZIP file.', count($this->archive->photo_ids), [
                'event' => $event->name,
            ]))
            ->line(__('The ZIP is available for :hours hours. After that, you can ask for it again from My purchases.', [
                'hours' => (int) config('photospeed.archive_hours'),
            ]))
            ->action(__('Download my photos'), LoginLink::purchase($notifiable, $event))
            ->line(__('The button signs you in without a password and works once, for :days days. After that, ask for a new link at :url.', [
                'days' => (int) config('photospeed.purchase_link_days'),
                'url' => route('login-link.create'),
            ]));
    }
}
