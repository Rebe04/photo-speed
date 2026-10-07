<?php

namespace App\Notifications;

use App\Enums\PayoutMethod;
use App\Models\PayoutAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de seguridad: cambiar la cuenta de pago es lo primero que haría
 * quien se robe una sesión.
 */
class PayoutAccountUpdated extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly PayoutAccount $account) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $summary = $this->account->summary();
        $destination = ($this->account->method === PayoutMethod::Nequi ? 'Nequi' : $summary['bank'])
            .' ••••'.$summary['last4'];

        return (new MailMessage)
            ->subject(__('Your payout details changed'))
            ->line(__('Your sales will now be paid to :destination.', ['destination' => $destination]))
            ->line(__('If you did not make this change, change your password and write to us right away.'))
            ->action(__('Review my payout details'), route('payout-account.edit'));
    }
}
