<?php

namespace App\Notifications;

use App\Models\Entitlement;
use App\Support\EmptyPackageLink;
use App\Support\Money;
use App\Support\Revenue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al comprador de un paquete que quedó sin fotos al cerrar la subida (§3.3,
 * 1.15b): los pasos, el plazo y el enlace a su paquete.
 */
class EmptyPackageNotice extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Entitlement $entitlement) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $entitlement = $this->entitlement->loadMissing(['event.rules', 'orderItem']);
        $event = $entitlement->event;
        $deadline = $event->emptyPackageDeadline()?->translatedFormat('j \d\e F \d\e Y');
        $refund = Revenue::emptyPackageRefund($entitlement->orderItem->price, $event->platformFeeBps());

        return (new MailMessage)
            ->subject(__('Your package for :event has no photos yet', ['event' => $event->name]))
            ->line($entitlement->bib_number !== null
                ? __('The photo upload for :event closed and we did not find photos with bib :bib.', ['event' => $event->name, 'bib' => $entitlement->bib_number])
                : __('The photo upload for :event closed and we did not find photos of you.', ['event' => $event->name]))
            ->line(__('Until :deadline you can search for yourself with a selfie, choose up to 20 unidentified photos where you appear, or ask for a refund of :amount: what you paid minus the platform fee.', [
                'deadline' => $deadline,
                'amount' => Money::format($refund),
            ]))
            ->action(__('Find my photos'), EmptyPackageLink::for($entitlement))
            ->line(__('After that date you lose the right to the refund.'));
    }
}
