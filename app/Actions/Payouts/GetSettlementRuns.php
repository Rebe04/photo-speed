<?php

namespace App\Actions\Payouts;

use App\Models\SettlementRun;

/**
 * Props de resources/js/pages/admin/finances/settlements.tsx (tarea 1.43):
 * el historial de cortes, el más reciente primero. Están también los
 * automáticos que no tuvieron nada que liquidar, para ver que corrieron.
 */
class GetSettlementRuns
{
    public const int PER_PAGE = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $runs = SettlementRun::query()
            ->with(['event:id,name', 'creator:id,name'])
            // payouts_count es la columna: lo que se creó en el corte.
            ->withCount('payouts as live_payouts')
            ->orderByDesc('cutoff_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return [
            'runs' => array_values(array_map(fn (SettlementRun $run): array => self::summary($run), $runs->items())),
            'pagination' => [
                'currentPage' => $runs->currentPage(),
                'lastPage' => $runs->lastPage(),
                'prevUrl' => $runs->previousPageUrl(),
                'nextUrl' => $runs->nextPageUrl(),
            ],
        ];
    }

    /**
     * Lo que se guardó al hacer el corte. Una liquidación cancelada después
     * se borra: `cancelled` las cuenta (necesita `live_payouts`).
     *
     * @return array<string, mixed>
     */
    public static function summary(SettlementRun $run): array
    {
        return [
            'id' => $run->id,
            'kind' => $run->kind->value,
            'event' => $run->event === null ? null : ['id' => $run->event->id, 'name' => $run->event->name],
            'cutoffAt' => $run->cutoff_at->toIso8601String(),
            // Vacío en el automático.
            'createdBy' => $run->creator?->name,
            'payouts' => $run->payouts_count,
            'amount' => $run->amount,
            'waiting' => $run->skipped_count,
            'cancelled' => max(0, $run->payouts_count - (int) $run->getAttribute('live_payouts')),
        ];
    }
}
