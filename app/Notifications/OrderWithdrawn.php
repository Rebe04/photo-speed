<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al comprador, cuando deshace una orden pagada (retracto, §9, tarea
 * 1.19c): cuánto le devolvemos, cómo y en qué plazo. Cuando el admin
 * registra la devolución le llega otro (SurplusPaymentRefunded).
 */
class OrderWithdrawn extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /** Días calendario que da la ley para devolver el dinero (Ley 1480, art. 47). */
    public const int REFUND_DAYS = 30;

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
        $order = $this->order->loadMissing('event');

        return (new MailMessage)
            ->subject(__('You undid your purchase from :event', ['event' => $order->event->name]))
            ->line(__('You undid order :order (:event). Its photos are no longer available to download.', [
                'order' => $order->id,
                'event' => $order->event->name,
            ]))
            ->line($order->subtotal === 0
                // Gratis con un cupón (§3.5): no se pagó nada.
                ? __('It was a free order: there is nothing to refund.')
                : __('We will refund you :amount, everything you paid, with the same payment method, within :days days. We will write to you when it is done.', [
                    'amount' => Money::format($order->subtotal),
                    'days' => self::REFUND_DAYS,
                ]));
    }
}
