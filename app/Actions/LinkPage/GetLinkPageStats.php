<?php

namespace App\Actions\LinkPage;

use App\Enums\LinkPageHitKind;
use App\Models\LinkPageHit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Las estadísticas de Admin → Enlaces (docs/ESPECIFICACION.md §8, tarea
 * 1.31) entre dos fechas, ambas incluidas, en hora de Colombia (la de la
 * aplicación). Sin fechas válidas, los últimos 7 días. El rango llega hasta
 * un año.
 */
class GetLinkPageStats
{
    public const int DEFAULT_DAYS = 7;

    public const int MAX_DAYS = 366;

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     totals: array{scans: int, visits: int, clicks: int},
     *     daily: list<array{date: string, scans: int, visits: int}>,
     *     clicks: list<array{label: string, type: string, clicks: int}>,
     * }
     */
    public function handle(?string $from, ?string $to): array
    {
        [$start, $end] = $this->range($from, $to);
        $until = $end->addDay();

        $hits = fn () => LinkPageHit::query()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $until);

        /** @var array<string, int> $totals */
        $totals = $hits()
            ->selectRaw('kind, count(*) as total')
            ->groupBy('kind')
            ->pluck('total', 'kind')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        $perDay = [];

        foreach ($hits()
            ->whereIn('kind', [LinkPageHitKind::Scan, LinkPageHitKind::Visit])
            ->selectRaw('date(created_at) as day, kind, count(*) as total')
            ->groupByRaw('date(created_at), kind')
            ->toBase()
            ->get() as $row) {
            $perDay[CarbonImmutable::parse((string) $row->day)->toDateString()][(string) $row->kind] = (int) $row->total;
        }

        $daily = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            $daily[] = [
                'date' => $date,
                'scans' => $perDay[$date][LinkPageHitKind::Scan->value] ?? 0,
                'visits' => $perDay[$date][LinkPageHitKind::Visit->value] ?? 0,
            ];
        }

        // Un enlace o evento borrado pierde su id: se agrupa por el nombre copiado.
        $clicks = $hits()
            ->where('kind', LinkPageHitKind::Click)
            ->selectRaw('link_page_link_id, event_id, max(label) as label, count(*) as total')
            ->groupBy('link_page_link_id', 'event_id', DB::raw('case when link_page_link_id is null and event_id is null then label end'))
            ->orderByDesc('total')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'label' => (string) ($row->label ?? ''),
                'type' => match (true) {
                    $row->link_page_link_id !== null => 'link',
                    $row->event_id !== null => 'event',
                    default => 'deleted',
                },
                'clicks' => (int) $row->total,
            ])
            ->values()
            ->all();

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'totals' => [
                'scans' => $totals[LinkPageHitKind::Scan->value] ?? 0,
                'visits' => $totals[LinkPageHitKind::Visit->value] ?? 0,
                'clicks' => $totals[LinkPageHitKind::Click->value] ?? 0,
            ],
            'daily' => $daily,
            'clicks' => array_values($clicks),
        ];
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function range(?string $from, ?string $to): array
    {
        $today = CarbonImmutable::today();
        $end = $this->date($to) ?? $today;
        $start = $this->date($from) ?? $end->subDays(self::DEFAULT_DAYS - 1);

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        if ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1);
        }

        return [$start, $end];
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $date : null;
    }
}
