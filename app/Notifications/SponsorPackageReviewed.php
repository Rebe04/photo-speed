<?php

namespace App\Notifications;

use App\Enums\SponsorPackageStatus;
use App\Models\SponsorPackage;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al organizador de que su paquete de fotos patrocinado quedó
 * aprobado (pagado en línea o con el comprobante revisado) o rechazado
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b).
 */
class SponsorPackageReviewed extends Notification implements ShouldQueueAfterCommit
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
        $package = $this->package->loadMissing('event');
        $photos = number_format($package->photos, 0, ',', '.');
        $mail = (new MailMessage)->action(__('See the sponsorship'), route('organizer.events.sponsorship.index', $package->event_id));

        if ($package->status === SponsorPackageStatus::Approved) {
            return $mail
                ->subject(__('Your package of :photos photos is ready', ['photos' => $photos]))
                ->line(__('We received :amount for :photos photos of :event. They are now part of the quota of the event, and the competitors download their photos for free.', [
                    'amount' => Money::format($package->amount),
                    'photos' => $photos,
                    'event' => $package->event->name,
                ]));
        }

        return $mail
            ->subject(__('We could not approve your package of :photos photos', ['photos' => $photos]))
            ->line(__('We reviewed the transfer receipt for :photos photos of :event and could not approve it: :reason', [
                'photos' => $photos,
                'event' => $package->event->name,
                'reason' => $package->rejection_reason,
            ]))
            ->line(__('You can buy the package again online or with another receipt.'));
    }
}
