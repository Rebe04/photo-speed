<?php

namespace App\Actions\Sales;

use App\Enums\BeneficiaryType;
use App\Models\Event;
use App\Support\PhotoSales;

/**
 * Ventas del evento para su organizador (resources/js/pages/organizer/events/sales.tsx,
 * tarea 1.17): qué fotógrafos tiene, cuántas fotos subió y vendió cada uno, y
 * su propia comisión. No ve lo que gana cada fotógrafo ni quién compró
 * (§12, decisión 22), así que el orden tampoco depende de lo ganado.
 */
class GetEventSales
{
    public function __construct(private GetEventRanking $ranking) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event): array
    {
        $photographers = $this->ranking->rows($event)
            ->sortBy([
                ['sold', 'desc'],
                ['uploaded', 'desc'],
                ['name', 'asc'],
            ])
            ->map(fn (array $row): array => [
                'name' => $row['name'],
                'uploaded' => $row['uploaded'],
                'sold' => $row['sold'],
            ])
            ->values();

        $commission = PhotoSales::balances(
            PhotoSales::ledger(BeneficiaryType::Organizer, $event->organizer_id)->where('orders.event_id', $event->id),
        );

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
            ],
            'uploadClosesAt' => $event->uploadClosesAt()?->toIso8601String(),
            'photographers' => $photographers->all(),
            'totals' => [
                'uploaded' => $photographers->sum('uploaded'),
                'sold' => $photographers->sum('sold'),
            ],
            'commission' => [...$commission, 'total' => array_sum($commission)],
        ];
    }
}
