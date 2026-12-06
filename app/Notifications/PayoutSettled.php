<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\Payout;
use App\Models\User;
use App\Support\Money;
use App\Support\SettlementStatement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al fotógrafo u organizador, cuando un corte le crea su liquidación (§3.4,
 * tarea 1.44): cuánto se le liquidó, el costo de transferencia, lo que
 * recibe, a qué cuenta y hasta cuándo llega, con el resumen por evento en
 * PDF. Cuando el admin registra la transferencia le llega PayoutPaid.
 */
class PayoutSettled extends Notification implements ShouldQueueAfterCommit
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
        $replace = [
            'amount' => Money::format($payout->transferAmount()),
            'destination' => SettlementStatement::maskedDestination($payout),
            'date' => SettlementStatement::payBy($payout)->translatedFormat('l j \d\e F'),
        ];

        $mail = (new MailMessage)
            ->subject(__('We settled your sales: you will receive :amount', $replace))
            ->line(__('We settled your sales up to the cut of :cut.', [
                'cut' => SettlementStatement::cutAt($payout)->translatedFormat('j \d\e F \d\e Y'),
            ]));

        if ($payout->transfer_fee > 0) {
            $mail->line(__('You earned :total; we deduct :fee for transfer and payment handling costs.', [
                'total' => Money::format($payout->amount),
                'fee' => Money::format($payout->transfer_fee),
            ]));
        }

        $mail->line(__('We will transfer :amount to your :destination by :date at the latest. You will get another email with the reference.', $replace))
            ->line(__('The attached PDF has the summary by event.'))
            ->attachData(SettlementStatement::pdf($payout), SettlementStatement::filename($payout), ['mime' => 'application/pdf']);

        return $notifiable->hasRole(Role::Photographer)
            ? $mail->action(__('See my sales'), route('dashboard'))
            : $mail->action(__('See my events'), route('organizer.events.index'));
    }
}
