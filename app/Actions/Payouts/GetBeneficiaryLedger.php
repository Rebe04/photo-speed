<?php

namespace App\Actions\Payouts;

use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\PayoutStatus;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\User;
use App\Support\LedgerBalances;
use Illuminate\Support\Str;

/**
 * Props de resources/js/pages/admin/finances/beneficiary.tsx (tarea 1.18):
 * el libro de un fotógrafo u organizador, con sus saldos, su cuenta de pago
 * completa (el admin hace la transferencia), la liquidación preparada y las
 * pagadas. Un usuario con los dos roles se liquida junto: tiene una sola
 * cuenta de pago.
 */
class GetBeneficiaryLedger
{
    public const int PER_PAGE = 25;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user): array
    {
        $user->load(['photographerProfile', 'organizerProfile', 'payoutAccount']);
        $account = $user->payoutAccount;
        $draft = Payout::query()->whereBelongsTo($user, 'beneficiary')->where('status', PayoutStatus::Draft)->with('creator:id,name')->first();

        $entries = LedgerEntry::query()
            ->where('beneficiary_id', $user->id)
            ->select('ledger_entries.*')
            ->selectRaw(LedgerBalances::held().' as held')
            ->with(['orderItem:id,order_id,type', 'orderItem.order:id,event_id', 'orderItem.order.event:id,name'])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return [
            'person' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'document' => $user->hasIdentityDocument()
                    ? $user->document_type->label().' '.$user->document_number
                    : null,
                'photographerName' => $user->photographerProfile?->display_name,
                'organizationName' => $user->organizerProfile?->organization_name,
            ],
            'payoutAccount' => $account === null ? null : [
                ...$account::destination($account->method, $account->details),
                'updatedAt' => $account->updated_at?->toIso8601String(),
            ],
            // Sin verificar en alguno de los roles de lo que falta pagarle, no se le liquida (§2.2).
            'verified' => PreparePayout::verified($user, LedgerEntry::query()
                ->where('beneficiary_id', $user->id)
                ->where('status', '!=', LedgerEntryStatus::Paid)
                ->distinct()
                ->get(['beneficiary_type'])
                ->map(fn (LedgerEntry $entry): BeneficiaryType => $entry->beneficiary_type)
                ->all()),
            'balances' => LedgerBalances::of($user->id),
            'draft' => $draft === null ? null : [
                'id' => $draft->id,
                'amount' => $draft->amount,
                'createdAt' => $draft->created_at?->toIso8601String(),
                'createdBy' => $draft->creator->name,
                'destination' => $draft->destinationDetails(),
            ],
            'payouts' => Payout::query()
                ->whereBelongsTo($user, 'beneficiary')
                ->where('status', PayoutStatus::Paid)
                ->with('payer:id,name')
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Payout $payout): array => [
                    'id' => $payout->id,
                    'amount' => $payout->amount,
                    'method' => $payout->method->value,
                    'last4' => Str::substr($payout->destinationDetails()['number'], -4),
                    'reference' => $payout->reference,
                    'paidAt' => $payout->paid_at?->toIso8601String(),
                    'paidBy' => $payout->payer?->name,
                ])
                ->values()
                ->all(),
            'entries' => array_values(array_map(fn (LedgerEntry $entry): array => [
                'id' => $entry->id,
                'createdAt' => $entry->created_at?->toIso8601String(),
                'event' => $entry->orderItem->order->event->name,
                'orderId' => $entry->orderItem->order_id,
                'itemType' => $entry->orderItem->type->value,
                'role' => $entry->beneficiary_type->value,
                'amount' => $entry->amount,
                'state' => self::state($entry),
                'availableAt' => $entry->available_at->toIso8601String(),
                'payoutId' => $entry->payout_id,
            ], $entries->items())),
            'pagination' => [
                'currentPage' => $entries->currentPage(),
                'lastPage' => $entries->lastPage(),
                'prevUrl' => $entries->previousPageUrl(),
                'nextUrl' => $entries->nextPageUrl(),
            ],
        ];
    }

    /**
     * Como lo cuenta LedgerBalances: pendiente, retenida hasta repartir su
     * paquete (cuenta como pendiente), disponible, en una liquidación
     * preparada o pagada.
     */
    private static function state(LedgerEntry $entry): string
    {
        return match (true) {
            $entry->status === LedgerEntryStatus::Paid => 'paid',
            $entry->payout_id !== null => 'reserved',
            (bool) $entry->getAttribute('held') => 'held',
            $entry->available_at->isFuture() => 'pending',
            default => 'available',
        };
    }
}
