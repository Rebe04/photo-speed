<?php

namespace App\Actions\Payouts;

use App\Enums\PayoutStatus;
use App\Models\LedgerEntry;
use App\Models\Payout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Descarta un borrador de liquidación que no se pagó (tarea 1.18): sus
 * partes quedan libres para la siguiente. Una liquidación pagada no se
 * cancela.
 */
class CancelPayout
{
    /**
     * @throws ValidationException si ya se pagó
     */
    public function handle(Payout $payout): void
    {
        DB::transaction(function () use ($payout): void {
            $payout = Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if ($payout->status !== PayoutStatus::Draft) {
                throw ValidationException::withMessages(['payout' => __('A paid payout cannot be cancelled.')]);
            }

            LedgerEntry::query()->whereBelongsTo($payout)->update(['payout_id' => null, 'updated_at' => now()]);

            $payout->delete();
        });
    }
}
