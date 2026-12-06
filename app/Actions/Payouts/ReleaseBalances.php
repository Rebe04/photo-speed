<?php

namespace App\Actions\Payouts;

use App\Enums\LedgerEntryStatus;
use App\Models\LedgerEntry;

/**
 * Pasa a `available` las partes del libro de los eventos que ya cerraron la
 * subida (docs/ESPECIFICACION.md §3.4, tareas 1.18 y 1.42). Corre cada hora
 * (`ledger:release`). Los saldos ya se calculan con `available_at`
 * (PhotoSales::balances) y el corte mira el cierre de la subida
 * (RunSettlement), así que esto solo deja el estado al día.
 */
class ReleaseBalances
{
    /**
     * @return int cuántas partes se liberaron
     */
    public function handle(): int
    {
        return LedgerEntry::query()
            ->where('status', LedgerEntryStatus::Pending)
            ->where('available_at', '<=', now())
            ->update(['status' => LedgerEntryStatus::Available, 'updated_at' => now()]);
    }
}
