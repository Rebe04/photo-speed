<?php

namespace App\Notifications;

use App\Models\SponsorPackage;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al superadmin de que un organizador subió el comprobante de la
 * transferencia de un paquete de fotos patrocinado: falta revisarlo
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b).
 */
class SponsorReceiptSubmitted extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly SponsorPackage $package) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $package = $this->package->loadMissing('event.organizer');

        return (new MailMessage)
            ->subject(__('A transfer receipt to review: :event', ['event' => $package->event->name]))
            ->line(__(':organizer uploaded the receipt of a transfer of :amount for :photos photos of :event.', [
                'organizer' => $package->event->organizer->name,
                'amount' => Money::format($package->amount),
                'photos' => number_format($package->photos, 0, ',', '.'),
                'event' => $package->event->name,
            ]))
            ->action(__('Review it'), route('admin.sponsored.index'));
    }
}
