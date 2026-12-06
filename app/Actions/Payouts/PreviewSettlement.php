<?php

namespace App\Actions\Payouts;

use App\Enums\BeneficiaryType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * La vista previa de «Liquidar ahora» (docs/ESPECIFICACION.md §3.4, tarea
 * 1.43): quién se liquidaría en este momento, con qué eventos y cuánto, y
 * quién espera y por qué. No escribe nada. Usa la misma lógica del corte
 * (RunSettlement::payable y RunSettlement::people).
 *
 * No cuenta los paquetes que el corte reparte justo antes de liquidar: dice
 * cuántos quedan por repartir, para avisar que el monto puede subir.
 */
class PreviewSettlement
{
    /**
     * @return array{people: list<array<string, mixed>>, payouts: int, amount: int, transferAmount: int, waiting: int, packagesPending: int}
     */
    public function handle(?Event $event = null): array
    {
        $cutoff = CarbonImmutable::now();
        $entries = RunSettlement::payable($cutoff, $event)->orderBy('ledger_entries.id')->get();
        $names = Event::query()->whereKey($entries->pluck('event_id')->unique()->all())->pluck('name', 'id');
        $fee = PlatformSetting::current();

        $people = RunSettlement::people($entries)
            ->map(function (array $row) use ($names, $fee): array {
                $transferFee = $row['waits'] === [] ? $fee->transferFee($row['total']) : 0;

                return [
                    'id' => $row['person']->id,
                    'name' => $row['person']->name,
                    'roles' => array_map(fn (BeneficiaryType $role): string => $role->value, $row['roles']),
                    'events' => $row['entries']
                        ->groupBy(fn (LedgerEntry $entry): int => (int) $entry->getAttribute('event_id'))
                        ->map(fn (Collection $own, int $eventId): array => [
                            'id' => $eventId,
                            'name' => (string) $names->get($eventId),
                            'amount' => (int) $own->sum('amount'),
                        ])
                        ->sortByDesc('amount')
                        ->values()
                        ->all(),
                    'amount' => $row['total'],
                    'transferFee' => $transferFee,
                    'transferAmount' => $row['total'] - $transferFee,
                    'waits' => $row['waits'],
                ];
            })
            // Primero a quienes se les liquida, el monto más alto primero.
            ->sortBy([
                fn (array $a, array $b): int => ($a['waits'] !== []) <=> ($b['waits'] !== []),
                fn (array $a, array $b): int => $b['amount'] <=> $a['amount'],
                fn (array $a, array $b): int => strcmp($a['name'], $b['name']),
            ])
            ->values();

        $settled = $people->filter(fn (array $row): bool => $row['waits'] === []);

        return [
            'people' => array_values($people->all()),
            'payouts' => $settled->count(),
            'amount' => (int) $settled->sum('amount'),
            'transferAmount' => (int) $settled->sum('transferAmount'),
            'waiting' => $people->count() - $settled->count(),
            'packagesPending' => $this->packagesPending($cutoff, $event),
        ];
    }

    /**
     * Los paquetes pagados sin repartir de los eventos que entran al corte:
     * el corte los reparte antes de liquidar, si sus fotos terminaron de
     * procesarse.
     */
    private function packagesPending(CarbonImmutable $cutoff, ?Event $event): int
    {
        return OrderItem::query()
            ->where('type', OrderItemType::Package)
            ->whereNull('settled_at')
            ->whereHas('order', fn (Builder $order) => $order
                ->where('status', OrderStatus::Paid)
                ->when($event !== null, fn (Builder $order) => $order->where('event_id', $event?->id))
                ->whereHas('event.rules', fn (Builder $rules) => $rules->where('upload_deadline', '<=', $cutoff)))
            ->count();
    }
}
