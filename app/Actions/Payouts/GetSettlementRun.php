<?php

namespace App\Actions\Payouts;

use App\Enums\BeneficiaryType;
use App\Models\Payout;
use App\Models\PayoutLine;
use App\Models\SettlementRun;
use Illuminate\Support\Facades\DB;

/**
 * Props de resources/js/pages/admin/finances/settlement.tsx (tarea 1.43):
 * el resumen de un corte por persona (sus liquidaciones) y por evento (la
 * suma de las líneas guardadas al crearlas). Una liquidación cancelada ya
 * no está: sus partes volvieron al siguiente corte.
 */
class GetSettlementRun
{
    /**
     * @return array<string, mixed>
     */
    public function handle(SettlementRun $run): array
    {
        $run->load(['event:id,name', 'creator:id,name'])->loadCount('payouts as live_payouts');

        $payouts = $run->payouts()
            ->with(['beneficiary:id,name', 'lines:id,payout_id,beneficiary_type'])
            ->orderByDesc('amount')
            ->orderBy('id')
            ->get();

        $events = PayoutLine::query()
            ->join('payouts', 'payouts.id', '=', 'payout_lines.payout_id')
            ->join('events', 'events.id', '=', 'payout_lines.event_id')
            ->where('payouts.settlement_run_id', $run->id)
            ->groupBy('payout_lines.event_id', 'events.name')
            ->select(['payout_lines.event_id', 'events.name'])
            ->selectRaw('sum(payout_lines.photos) as photos, sum(payout_lines.packages) as packages')
            ->selectRaw('sum(case when payout_lines.beneficiary_type = ? then payout_lines.amount else 0 end) as photographers', [BeneficiaryType::Photographer->value])
            ->selectRaw('sum(case when payout_lines.beneficiary_type = ? then payout_lines.amount else 0 end) as organizer', [BeneficiaryType::Organizer->value])
            ->selectRaw('sum(payout_lines.amount) as amount')
            ->orderByDesc(DB::raw('sum(payout_lines.amount)'))
            ->orderBy('events.name')
            ->toBase()
            ->get();

        return [
            'run' => GetSettlementRuns::summary($run),
            'people' => $payouts->map(fn (Payout $payout): array => [
                'id' => $payout->id,
                'beneficiary' => ['id' => $payout->beneficiary_id, 'name' => $payout->beneficiary->name],
                'roles' => $payout->lines->map(fn (PayoutLine $line): string => $line->beneficiary_type->value)->unique()->values()->all(),
                'amount' => $payout->amount,
                'transferFee' => $payout->transfer_fee,
                'transferAmount' => $payout->transferAmount(),
                'status' => $payout->status->value,
                'paidAt' => $payout->paid_at?->toIso8601String(),
            ])->values()->all(),
            'events' => $events->map(fn (object $row): array => [
                'id' => (int) $row->event_id,
                'name' => (string) $row->name,
                'photos' => (int) $row->photos,
                'packages' => (int) $row->packages,
                'photographers' => (int) $row->photographers,
                'organizer' => (int) $row->organizer,
                'amount' => (int) $row->amount,
            ])->values()->all(),
        ];
    }
}
