<?php

namespace App\Notifications;

use App\Enums\SurplusReason;
use App\Models\Payment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al comprador, cuando el admin registra la devolución de un pago que no
 * pagó su orden (§9, tarea 1.18b) o de una orden que deshizo (retracto,
 * 1.19c): cuánto, por qué y la referencia.
 */
class SurplusPaymentRefunded extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Payment $payment) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $payment = $this->payment->loadMissing(['order.event', 'sponsorPackage.event']);
        $order = $payment->order;
        $pesos = $payment->chargedPesos();
        $amount = $pesos !== null ? Money::format($pesos) : $payment->charged_currency.' '.number_format(($payment->charged_cents ?? 0) / 100, 2, ',', '.');

        return (new MailMessage)
            ->subject(__('We refunded you :amount', ['amount' => $amount]))
            ->line($order !== null
                ? __('We refunded :amount of a payment we received for order :order (:event).', [
                    'amount' => $amount,
                    'order' => $order->id,
                    'event' => $order->event->name,
                ])
                // El paquete de un evento patrocinado (1.28b).
                : __('We refunded :amount of a payment we received for the photo package of :event.', [
                    'amount' => $amount,
                    'event' => $payment->sponsorPackage?->event->name,
                ]))
            ->line($order === null ? __('The package was already paid, or the payment did not match its price, so that payment was extra.') : match ($payment->surplus_reason) {
                SurplusReason::Duplicate => __('The order was already paid, so that payment was extra. Your photos are still yours.'),
                SurplusReason::Withdrawal => __('You undid the purchase within the withdrawal period, so we refunded everything you paid.'),
                default => __('The payment did not match the order total, so the order was not paid with it.'),
            })
            ->line(__('Date: :date. Reference: :reference.', [
                'date' => $payment->refunded_at?->translatedFormat('j \d\e F \d\e Y'),
                'reference' => $payment->refund_reference,
            ]));
    }
}
