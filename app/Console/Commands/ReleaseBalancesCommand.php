<?php

namespace App\Console\Commands;

use App\Actions\Payouts\ReleaseBalances;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ledger:release')]
#[Description('Pasa a disponibles las partes del libro de los eventos que cerraron la subida')]
class ReleaseBalancesCommand extends Command
{
    /**
     * Se programa en routes/console.php.
     */
    public function handle(ReleaseBalances $release): int
    {
        $released = $release->handle();

        $this->components->info("Partes liberadas: {$released}.");

        return self::SUCCESS;
    }
}
