<?php

namespace App\Actions\Payouts;

use App\Enums\LedgerEntryStatus;
use App\Models\LedgerEntry;
use App\Support\LedgerBalances;

/**
 * Pasa a `available` las partes del libro que cumplieron sus días de
 * retención (docs/ESPECIFICACION.md §3.4, tarea 1.18). Corre cada hora
 * (`ledger:release`). Los saldos ya se calculan con `available_at`
 * (PhotoSales::balances) y la liquidación toma las partes por su fecha, así
 * que esto solo deja el estado al día. La comisión del organizador por un
 * paquete sin repartir sigue pendiente (LedgerBalances::held()).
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
            ->whereRaw('not '.LedgerBalances::held())
            ->update(['status' => LedgerEntryStatus::Available, 'updated_at' => now()]);
    }
}
