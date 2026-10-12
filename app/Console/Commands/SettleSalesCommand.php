<?php

namespace App\Console\Commands;

use App\Actions\Sales\SettleSales;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sales:settle')]
#[Description('Reparte los paquetes de los eventos que cerraron la subida, resuelve los paquetes sin fotos y registra las ventas que quedaron sin registrar')]
class SettleSalesCommand extends Command
{
    /**
     * Se programa en routes/console.php.
     */
    public function handle(SettleSales $settle): int
    {
        $settled = $settle->handle();

        $this->components->info("Ventas registradas: {$settled['orders']}. Paquetes repartidos: {$settled['packages']}. Paquetes sin fotos que encontraron fotos: {$settled['identified']}; vencidos: {$settled['expired']}.");

        return self::SUCCESS;
    }
}
