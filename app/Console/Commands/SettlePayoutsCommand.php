<?php

namespace App\Console\Commands;

use App\Actions\Payouts\RunSettlement;
use App\Enums\SettlementKind;
use App\Models\SettlementRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payouts:settle')]
#[Description('Corte automático de liquidaciones: liquida a fotógrafos y organizadores lo de los eventos que cerraron la subida')]
class SettlePayoutsCommand extends Command
{
    /**
     * Se programa en routes/console.php el 15 y el último día del mes
     * (SettlementSchedule). Una vez por día: si se repite, no hace nada.
     */
    public function handle(RunSettlement $settlement): int
    {
        $done = SettlementRun::query()
            ->where('kind', SettlementKind::Scheduled)
            ->where('created_at', '>=', now()->startOfDay())
            ->exists();

        if ($done) {
            $this->components->warn('El corte automático de hoy ya se hizo.');

            return self::SUCCESS;
        }

        $run = $settlement->handle(SettlementKind::Scheduled);

        $this->components->info("Liquidaciones: {$run->payouts_count}. Monto: {$run->amount}. Sin liquidar (sin verificar o sin cuenta de pago): {$run->skipped_count}.");

        return self::SUCCESS;
    }
}
