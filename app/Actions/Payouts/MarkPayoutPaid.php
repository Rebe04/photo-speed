<?php

namespace App\Actions\Payouts;

use App\Enums\LedgerEntryStatus;
use App\Enums\PayoutStatus;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\User;
use App\Notifications\PayoutPaid;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Segundo paso de una liquidación (docs/ESPECIFICACION.md §3.4, tarea
 * 1.18): el admin ya hizo la transferencia y registra su referencia. Las
 * partes del borrador quedan pagadas y al beneficiario le llega un correo.
 */
class MarkPayoutPaid
{
    /**
     * @throws ValidationException si ya no es un borrador
     */
    public function handle(Payout $payout, string $reference, CarbonImmutable $paidAt, User $admin): Payout
    {
        $payout = DB::transaction(function () use ($payout, $reference, $paidAt, $admin): Payout {
            $payout = Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if ($payout->status !== PayoutStatus::Draft) {
                throw ValidationException::withMessages(['payout' => __('This payout was already registered.')]);
            }

            $payout->forceFill([
                'status' => PayoutStatus::Paid,
                'reference' => $reference,
                'paid_at' => $paidAt,
                'paid_by' => $admin->id,
            ])->save();

            LedgerEntry::query()->whereBelongsTo($payout)->update([
                'status' => LedgerEntryStatus::Paid,
                'updated_at' => now(),
            ]);

            return $payout;
        });

        $payout->beneficiary->notify(new PayoutPaid($payout));

        return $payout;
    }
}
