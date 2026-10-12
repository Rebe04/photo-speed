<?php

namespace App\Listeners;

use App\Actions\Sales\RecordSale;
use App\Events\OrderPaid;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Al pagarse una orden, sus derechos de descarga y su reparto
 * (docs/ESPECIFICACION.md §4.3, tarea 1.15). En la cola, fuera del aviso de
 * la pasarela. Si el job se pierde, `sales:settle` lo vuelve a hacer.
 */
class RecordOrderSale implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(private RecordSale $record) {}

    public function handle(OrderPaid $event): void
    {
        $this->record->handle($event->order);
    }
}
