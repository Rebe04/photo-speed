<?php

namespace App\Console\Commands;

use App\Actions\Payments\SyncPayment;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Payments\PaymentGateway;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('payments:reconcile')]
#[Description('Pregunta a la pasarela por los pagos que siguen pendientes, por si su aviso se perdió')]
class ReconcilePayments extends Command
{
    /** Minutos que se le dan al aviso antes de preguntar. */
    public const int AFTER_MINUTES = 5;

    /** Días que se sigue preguntando por un pago pendiente. */
    public const int FOR_DAYS = 7;

    /**
     * El aviso de la pasarela es la vía normal (docs/ESPECIFICACION.md §9);
     * esto cubre el que no llegó: el servidor caído, un despliegue, una red.
     * Se programa en routes/console.php.
     */
    public function handle(PaymentGateway $gateway, SyncPayment $sync): int
    {
        $synced = 0;

        Payment::query()
            ->where('gateway', $gateway->name())
            ->where('status', PaymentStatus::Pending)
            ->whereBetween('created_at', [now()->subDays(self::FOR_DAYS), now()->subMinutes(self::AFTER_MINUTES)])
            // Por id: resolver un pago lo saca de la consulta.
            ->eachById(function (Payment $payment) use ($sync, &$synced): void {
                try {
                    if ($sync->handle($payment)->status !== PaymentStatus::Pending) {
                        $synced++;
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
            });

        $this->components->info("Pagos resueltos: {$synced}.");

        return self::SUCCESS;
    }
}
