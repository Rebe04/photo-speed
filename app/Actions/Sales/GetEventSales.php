<?php

namespace App\Actions\Sales;

use App\Enums\BeneficiaryType;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\PhotoDownload;
use App\Models\SponsorPackage;
use App\Support\PhotoSales;
use App\Support\SettlementSchedule;
use Illuminate\Database\Eloquent\Builder;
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

        $ledger = PhotoSales::ledger(BeneficiaryType::Organizer, $event->organizer_id)->where('orders.event_id', $event->id);
        $commission = PhotoSales::balances($ledger);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                // Sin dorsales no hay pestaña «Dorsales» (1.23).
                'usesBibs' => $event->uses_bibs,
                // Patrocinado: sin cupones (§3.6, 1.28).
                'sponsored' => $event->sponsored,
            ],
            'packagesPending' => PhotoSales::packagesPending($event->id),
            'photographers' => $photographers->all(),
            'totals' => [
                'uploaded' => $photographers->sum('uploaded'),
                'sold' => $photographers->sum('sold'),
            ],
            'commission' => [...$commission, 'total' => array_sum($commission)],
            // Lo que ya entró a un corte llega a más tardar ese día (1.43).
            'settlingBy' => PhotoSales::settlingBy($ledger),
            // Su parte entra al primer corte después del cierre de la subida (§3.4, 1.43).
            'nextCut' => SettlementSchedule::next()->toIso8601String(),
            'sponsorship' => $event->sponsored ? $this->sponsorship($event) : null,
        ];
    }

    /**
     * El evento patrocinado (§3.6, 1.28): las fotos que pagó, las que usaron
     * sus fotógrafos y cuántos se llevaron sus fotos gratis.
     *
     * @return array<string, mixed>
     */
    private function sponsorship(Event $event): array
    {
        return [
            'quota' => $event->sponsoredPhotosQuota(),
            'used' => $event->sponsoredPhotosUsed(),
            'orders' => $event->orders()->where('status', OrderStatus::Paid)->count(),
            'downloads' => PhotoDownload::query()->whereHas('photo', fn (Builder $photos) => $photos->where('event_id', $event->id))->count(),
            'packages' => $event->sponsorPackages()->approved()->oldest('id')->get()->map(fn (SponsorPackage $package): array => [
                'id' => $package->id,
                'photos' => $package->photos,
                'amount' => $package->amount,
                'createdAt' => $package->created_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
