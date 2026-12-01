<?php

namespace App\Notifications;

use App\Enums\PayoutMethod;
use App\Enums\Role;
use App\Models\Payout;
use App\Models\User;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Al fotógrafo u organizador, cuando el admin registra su liquidación
 * (§3.4, tarea 1.18): cuánto se le transfirió, a qué cuenta (enmascarada)
 * y la referencia, y lo que se descontó por costos de transferencia (1.39).
 */
class PayoutPaid extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Payout $payout) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $payout = $this->payout;
        $destination = $payout->destinationDetails();
        $replace = [
            'amount' => Money::format($payout->transferAmount()),
            'last4' => Str::substr($destination['number'], -4),
            'bank' => $destination['bank'],
        ];

        $mail = (new MailMessage)
            ->subject(__('We paid you :amount', ['amount' => $replace['amount']]))
            ->line($payout->method === PayoutMethod::Nequi
                ? __('We sent :amount to your Nequi ending in :last4.', $replace)
                : __('We transferred :amount to your :bank account ending in :last4.', $replace))
            ->line(__('Date: :date. Reference: :reference.', [
                'date' => $payout->paid_at?->translatedFormat('j \d\e F \d\e Y'),
                'reference' => $payout->reference,
            ]));

        // El costo de transferencia solo se cuenta aquí, no en su panel (1.39).
        if ($payout->transfer_fee > 0) {
            $mail->line(__('Your available balance was :total; we deducted :fee for transfer and payment handling costs.', [
                'total' => Money::format($payout->amount),
                'fee' => Money::format($payout->transfer_fee),
            ]));
        }

        return $notifiable->hasRole(Role::Photographer)
            ? $mail->action(__('See my sales'), route('dashboard'))
            : $mail->action(__('See my events'), route('organizer.events.index'));
    }
}
