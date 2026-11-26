<?php

namespace App\Notifications;

use App\Enums\OrderItemType;
use App\Models\Order;
use App\Models\User;
use App\Support\Deadline;
use App\Support\LoginLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al comprador, cuando su orden pagada ya tiene sus derechos de descarga
 * (§4.3, paso 5, tarea 1.16): el enlace a sus fotos en «Mis compras», que
 * inicia sesión sin contraseña.
 */
class PurchaseReady extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $order = $this->order->loadMissing(['event.rules', 'items']);
        $event = $order->event;
        $closesAt = $event->uploadClosesAt();
        $hasPackage = $order->items->contains('type', OrderItemType::Package);

        $mail = (new MailMessage)
            ->subject(__('Your photos from :event are ready', ['event' => $event->name]))
            ->line(__('We received your payment for order :order. Your photos are ready to download, without watermark.', ['order' => $order->id]));

        if ($hasPackage && $closesAt?->isFuture()) {
            $mail->line(__('The photos of your package keep arriving until :date, when the photo upload closes. You will find them in the same place.', [
                'date' => Deadline::format($closesAt),
            ]));
        }

        return $mail
            ->action(__('See and download my photos'), LoginLink::purchase($notifiable, $event))
            ->line(__('The button signs you in without a password and works once, for :days days. After that, ask for a new link at :url.', [
                'days' => (int) config('photospeed.purchase_link_days'),
                'url' => route('login-link.create'),
            ]));
    }
}
