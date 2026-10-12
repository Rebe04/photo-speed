<?php

namespace App\Console\Commands;

use App\Actions\Payments\ExpireOrders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:expire')]
#[Description('Vence las órdenes sin pagar y cierra los intentos de pago que nunca llegaron a la pasarela')]
class ExpireOrdersCommand extends Command
{
    /**
     * Se programa en routes/console.php.
     */
    public function handle(ExpireOrders $expire): int
    {
        $expired = $expire->handle();

        $this->components->info("Órdenes vencidas: {$expired['orders']}. Intentos cerrados: {$expired['payments']}.");

        return self::SUCCESS;
    }
}
