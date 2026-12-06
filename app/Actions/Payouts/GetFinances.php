<?php

namespace App\Actions\Payouts;

use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SponsorPackageSource;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\SponsorPackage;
use App\Models\User;
use App\Support\LedgerBalances;
use App\Support\Revenue;
use App\Support\SettlementSchedule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Props de resources/js/pages/admin/finances/index.tsx (tarea 1.18): el
 * cuadre del libro contable, las liquidaciones preparadas que falta
 * transferir y los saldos de fotógrafos y organizadores, primero los que
 * tienen más por liquidar.
 */
class GetFinances
{
    public const int PER_PAGE = 30;

    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $balances = LedgerBalances::select(
            DB::table('ledger_entries')
                ->whereNotNull('beneficiary_id')
                ->groupBy('beneficiary_id')
                ->select('beneficiary_id')
                ->selectRaw('bool_or(beneficiary_type = ?) as is_photographer, bool_or(beneficiary_type = ?) as is_organizer', [
                    BeneficiaryType::Photographer->value,
                    BeneficiaryType::Organizer->value,
                ])
                // Los roles de lo que falta pagar: en esos tiene que estar verificado.
                ->selectRaw('bool_or(beneficiary_type = ? and status <> ?) as owed_photographer, bool_or(beneficiary_type = ? and status <> ?) as owed_organizer', [
                    BeneficiaryType::Photographer->value,
                    LedgerEntryStatus::Paid->value,
                    BeneficiaryType::Organizer->value,
                    LedgerEntryStatus::Paid->value,
                ]),
        );

        $beneficiaries = User::query()
            ->joinSub($balances, 'balances', 'balances.beneficiary_id', '=', 'users.id')
            ->select(['users.id', 'users.name', 'users.email', 'balances.*'])
            ->withExists('payoutAccount')
            ->with(['photographerProfile:id,user_id,verified_at', 'organizerProfile:id,user_id,status'])
            ->orderByDesc('balances.available')
            ->orderByDesc('balances.reserved')
            ->orderByDesc('balances.pending')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(self::PER_PAGE);

        return [
            'book' => $this->book(),
            // El próximo corte automático de liquidación (1.42).
            'nextCut' => SettlementSchedule::next()->toIso8601String(),
            'totals' => LedgerBalances::row(LedgerBalances::select(DB::table('ledger_entries')->whereNotNull('beneficiary_id'))->first()),
            'drafts' => Payout::query()
                ->where('status', PayoutStatus::Draft)
                ->with('beneficiary:id,name')
                ->oldest()
                ->get()
                ->map(fn (Payout $payout): array => [
                    'id' => $payout->id,
                    'amount' => $payout->amount,
                    'transferAmount' => $payout->transferAmount(),
                    'createdAt' => $payout->created_at?->toIso8601String(),
                    'beneficiary' => ['id' => $payout->beneficiary_id, 'name' => $payout->beneficiary->name],
                ])
                ->values()
                ->all(),
            // Lo que pagaron los organizadores por los eventos patrocinados
            // (§3.6, 1.28): ingreso de la plataforma, fuera del libro de ventas.
            'sponsored' => $this->sponsored(),
            // Pagos sobrantes que falta devolver a mano (1.18b).
            'pendingRefunds' => Payment::query()->whereNotNull('refund_due_at')->whereNull('refunded_at')->count(),
            'beneficiaries' => array_values(array_map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'isPhotographer' => (bool) $user->getAttribute('is_photographer'),
                'isOrganizer' => (bool) $user->getAttribute('is_organizer'),
                'hasPayoutAccount' => (bool) $user->getAttribute('payout_account_exists'),
                'verified' => RunSettlement::verified($user, array_values(array_filter([
                    $user->getAttribute('owed_photographer') ? BeneficiaryType::Photographer : null,
                    $user->getAttribute('owed_organizer') ? BeneficiaryType::Organizer : null,
                ]))),
                'balances' => LedgerBalances::row((object) $user->getAttributes()),
            ], $beneficiaries->items())),
            'pagination' => [
                'currentPage' => $beneficiaries->currentPage(),
                'lastPage' => $beneficiaries->lastPage(),
                'prevUrl' => $beneficiaries->previousPageUrl(),
                'nextUrl' => $beneficiaries->nextPageUrl(),
            ],
        ];
    }

    /**
     * Los paquetes aprobados de los eventos patrocinados (§3.6, 1.28 y
     * 1.28b): ingreso de la plataforma fuera del libro de ventas. Los
     * últimos, con el organizador y su NIT, para facturarlos por fuera.
     *
     * @return array<string, mixed>
     */
    private function sponsored(): array
    {
        $approved = SponsorPackage::query()->approved();

        return [
            'packages' => (clone $approved)->count(),
            'photos' => (int) (clone $approved)->sum('photos'),
            'amount' => (int) (clone $approved)->sum('amount'),
            // La comisión de la pasarela de los pagados en línea.
            'gatewayFees' => (int) (clone $approved)->where('source', SponsorPackageSource::Online)->get(['amount'])
                ->sum(fn (SponsorPackage $package): int => Revenue::gatewayFee($package->amount)),
            'recent' => (clone $approved)
                ->with(['event:id,name,organizer_id', 'event.organizer:id,name', 'event.organizer.organizerProfile:id,user_id,organization_name,nit'])
                ->latest('approved_at')
                ->limit(50)
                ->get()
                ->map(fn (SponsorPackage $package): array => [
                    'id' => $package->id,
                    'event' => $package->event->name,
                    'organizer' => $package->event->organizer->organizerProfile->organization_name ?? $package->event->organizer->name,
                    'nit' => $package->event->organizer->organizerProfile?->nit,
                    'photos' => $package->photos,
                    'amount' => $package->amount,
                    'method' => $package->method->label(),
                    'approvedAt' => $package->approved_at?->toIso8601String(),
                ])
                ->all(),
        ];
    }

    /**
     * El cuadre: lo cobrado en las órdenes registradas es la comisión de la
     * pasarela más las partes del libro (§3.2). Una diferencia es un error
     * que hay que revisar. Las órdenes pagadas que todavía no se registran (las
     * registra OrderPaid segundos después, o sales:settle) quedan aparte.
     *
     * Las consultas leen la misma foto de la base (REPEATABLE READ): una
     * venta registrada entre una y otra no descuadra el libro.
     *
     * @return array<string, mixed>
     */
    private function book(): array
    {
        return DB::transaction(function (): array {
            // Solo al empezar la transacción; dentro de otra (los tests) ya no se puede.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }

            return $this->readBook();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function readBook(): array
    {
        $paid = DB::table('orders')->where('status', OrderStatus::Paid->value);
        $recorded = fn (Builder $orders, bool $exists) => $orders->{$exists ? 'whereExists' : 'whereNotExists'}(fn (Builder $items) => $items
            ->selectRaw('1')
            ->from('order_items')
            ->join('entitlements', 'entitlements.order_item_id', '=', 'order_items.id')
            ->whereColumn('order_items.order_id', 'orders.id'));

        $orders = $recorded(clone $paid, true)
            ->selectRaw('coalesce(sum(subtotal), 0) as collected, coalesce(sum(gateway_fee), 0) as gateway')
            ->first();

        $parts = DB::table('ledger_entries')->selectRaw(
            'coalesce(sum(case when beneficiary_type = ? then amount end), 0) as platform,'
            .' coalesce(sum(case when beneficiary_type = ? then amount end), 0) as organizers,'
            .' coalesce(sum(case when beneficiary_type = ? and beneficiary_id is not null then amount end), 0) as photographers,'
            .' coalesce(sum(case when beneficiary_type = ? and beneficiary_id is null then amount end), 0) as unassigned',
            [BeneficiaryType::Platform->value, BeneficiaryType::Organizer->value, BeneficiaryType::Photographer->value, BeneficiaryType::Photographer->value],
        )->first();

        $withdrawn = DB::table('orders')
            ->whereNotNull('withdrawn_at')
            ->selectRaw('count(*) as orders, coalesce(sum(gateway_fee), 0) as fees')
            ->first();

        $book = [
            'collected' => (int) ($orders->collected ?? 0),
            'gateway' => (int) ($orders->gateway ?? 0),
            'platform' => (int) ($parts->platform ?? 0),
            'organizers' => (int) ($parts->organizers ?? 0),
            'photographers' => (int) ($parts->photographers ?? 0),
            'unassigned' => (int) ($parts->unassigned ?? 0),
        ];

        return [
            ...$book,
            'difference' => $book['collected'] - $book['gateway'] - $book['platform'] - $book['organizers']
                - $book['photographers'] - $book['unassigned'],
            'unrecordedOrders' => $recorded(clone $paid, false)->count(),
            // Las órdenes deshechas no están en lo cobrado ni en el libro; la
            // comisión de la pasarela la asumió la plataforma (1.19c).
            'withdrawals' => [
                'orders' => (int) ($withdrawn->orders ?? 0),
                'gatewayFees' => (int) ($withdrawn->fees ?? 0),
            ],
            // Lo que la plataforma se quedó de las liquidaciones pagadas por
            // costos de transferencia (1.39). Está dentro de lo que se les
            // debía a fotógrafos y organizadores: no cambia el cuadre.
            'transferFees' => (int) DB::table('payouts')->where('status', PayoutStatus::Paid->value)->sum('transfer_fee'),
        ];
    }
}
