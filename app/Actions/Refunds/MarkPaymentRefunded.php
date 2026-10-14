<?php

namespace App\Actions\Refunds;

use App\Models\Payment;
use App\Models\User;
use App\Notifications\SurplusPaymentRefunded;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El admin ya devolvió a mano un pago sobrante (docs/ESPECIFICACION.md §9,
 * tarea 1.18b), o el de una orden deshecha (retracto, 1.19c), y registra su
 * referencia. Al comprador le llega un correo. El libro no cambia: el pago
 * sobrante nunca entró al reparto, y las partes de la orden deshecha se
 * borraron al deshacerla.
 */
class MarkPaymentRefunded
{
    /**
     * @throws ValidationException si no es un pago sobrante o ya se devolvió
     */
    public function handle(Payment $payment, string $reference, CarbonImmutable $refundedAt, User $admin): Payment
    {
        $payment = DB::transaction(function () use ($payment, $reference, $refundedAt, $admin): Payment {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->refund_due_at === null) {
                throw ValidationException::withMessages(['payment' => __('This payment paid its order: there is nothing to refund.')]);
            }

            if ($payment->refunded_at !== null) {
                throw ValidationException::withMessages(['payment' => __('This refund was already registered.')]);
            }

            $payment->forceFill([
                'refunded_at' => $refundedAt,
                'refunded_by' => $admin->id,
                'refund_reference' => $reference,
            ])->save();

            return $payment;
        });

        $payment->order->buyer->notify(new SurplusPaymentRefunded($payment));

        return $payment;
    }
}
