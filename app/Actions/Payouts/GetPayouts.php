<?php

namespace App\Actions\Payouts;

use App\Enums\PayoutStatus;
use App\Models\Payout;
use Illuminate\Support\Str;

/**
 * Props de resources/js/pages/admin/finances/payouts.tsx (tarea 1.18): el
 * historial de liquidaciones, primero las preparadas que falta transferir y
 * luego las pagadas, la más reciente primero.
 */
class GetPayouts
{
    public const int PER_PAGE = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $payouts = Payout::query()
            ->with('beneficiary:id,name')
            ->orderByRaw('case when status = ? then 0 else 1 end', [PayoutStatus::Draft->value])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return [
            'payouts' => array_values(array_map(fn (Payout $payout): array => [
                'id' => $payout->id,
                'beneficiary' => ['id' => $payout->beneficiary_id, 'name' => $payout->beneficiary->name],
                'amount' => $payout->amount,
                'transferFee' => $payout->transfer_fee,
                'transferAmount' => $payout->transferAmount(),
                'method' => $payout->method->value,
                'last4' => Str::substr($payout->destinationDetails()['number'], -4),
                'reference' => $payout->reference,
                'status' => $payout->status->value,
                'createdAt' => $payout->created_at?->toIso8601String(),
                'paidAt' => $payout->paid_at?->toIso8601String(),
            ], $payouts->items())),
            'pagination' => [
                'currentPage' => $payouts->currentPage(),
                'lastPage' => $payouts->lastPage(),
                'prevUrl' => $payouts->previousPageUrl(),
                'nextUrl' => $payouts->nextPageUrl(),
            ],
        ];
    }
}
