<?php

namespace App\Actions\Sales;

use App\Enums\BeneficiaryType;
use App\Models\Event;
use App\Support\PhotoSales;
use Illuminate\Support\Str;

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
        $photographers = $this->ranking->rows($event, byEarnings: false)
            ->sortBy([
                ['sold', 'desc'],
                ['uploaded', 'desc'],
                fn (array $a, array $b): int => strcmp(Str::lower(Str::ascii($a['name'])), Str::lower(Str::ascii($b['name']))),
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
                // Sin dorsales no hay pestaña «Dorsales» (1.23).
                'usesBibs' => $event->uses_bibs,
            ],
            'packagesPending' => PhotoSales::packagesPending($event->id),
            'photographers' => $photographers->all(),
            'totals' => [
                'uploaded' => $photographers->sum('uploaded'),
                'sold' => $photographers->sum('sold'),
            ],
            'commission' => [...$commission, 'total' => array_sum($commission)],
        ];
    }
}
