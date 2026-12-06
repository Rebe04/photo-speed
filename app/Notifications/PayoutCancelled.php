<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Al fotógrafo u organizador, cuando el admin cancela una liquidación de un
 * corte que todavía no se transfirió (§3.4, tarea 1.44): el saldo vuelve y
 * entra al próximo corte. Lleva los datos sueltos porque la liquidación se
 * borra al cancelarla.
 */
class PayoutCancelled extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public readonly int $amount,
        public readonly CarbonImmutable $cutAt,
        public readonly CarbonImmutable $nextCut,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $replace = [
            'amount' => Money::format($this->amount),
            'cut' => $this->cutAt->translatedFormat('j \d\e F'),
            'next' => $this->nextCut->translatedFormat('j \d\e F'),
        ];

        $mail = (new MailMessage)
            ->subject(__('We cancelled your settlement of :amount', $replace))
            ->line(__('We cancelled your settlement of :amount from the cut of :cut, before transferring it.', $replace))
            ->line(__('That balance is still yours and enters the next cut, on :next.', $replace));

        return $notifiable->hasRole(Role::Photographer)
            ? $mail->action(__('See my sales'), route('dashboard'))
            : $mail->action(__('See my events'), route('organizer.events.index'));
    }
}
