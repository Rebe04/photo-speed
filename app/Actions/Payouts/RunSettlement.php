<?php

namespace App\Actions\Payouts;

use App\Actions\Sales\SettlePackage;
use App\Actions\Sales\SettleSales;
use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementKind;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payout;
use App\Models\PayoutLine;
use App\Models\PlatformSetting;
use App\Models\SettlementRun;
use App\Models\User;
use App\Notifications\PayoutSettled;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Un corte de liquidación (docs/ESPECIFICACION.md §3.4, tarea 1.42): crea
 * de una vez la liquidación de cada fotógrafo y organizador con lo que se
 * le debe, con el resumen por evento, y queda por transferir. Después el
 * admin registra cada transferencia (MarkPayoutPaid).
 *
 * - **Automático** (`payouts:settle`, el 15 y el último día del mes) y
 *   **«Liquidar ahora» general:** todos los eventos cuya subida ya cerró.
 *   Antes registra las ventas y reparte los paquetes que `sales:settle`
 *   todavía no alcanzó; los que no se puedan, esperan al siguiente corte.
 * - **«Liquidar ahora» de un evento:** solo las partes de ese evento, con
 *   su subida cerrada, sus ventas registradas y sus paquetes repartidos.
 *
 * No hay días de retención ni se espera el retracto: si después hay una
 * devolución, la plataforma la asume (WithdrawOrder). Una persona se
 * liquida con todos sus roles, solo si está verificada en cada uno y tiene
 * cuenta de pago; si no, su saldo espera al siguiente corte.
 */
class RunSettlement
{
    public function __construct(
        private readonly SettleSales $sales,
        private readonly SettlePackage $settle,
    ) {}

    /**
     * @throws ValidationException si «Liquidar ahora» no tiene nada que liquidar o el evento no está listo
     */
    public function handle(SettlementKind $kind, ?User $admin = null, ?Event $event = null): SettlementRun
    {
        if (($kind === SettlementKind::Event) !== ($event !== null)) {
            throw new InvalidArgumentException('Only the settlement of an event takes an event.');
        }

        if ($event !== null) {
            $this->prepareEvent($event);
        } else {
            $this->sales->handle();
        }

        $run = DB::transaction(function () use ($kind, $admin, $event): SettlementRun {
            $cutoff = CarbonImmutable::now();
            // En orden y solo las filas del libro, para no cruzar bloqueos con otra escritura.
            $entries = self::payable($cutoff, $event)->orderBy('ledger_entries.id')->lock('for update of ledger_entries')->get();

            if ($entries->isEmpty() && $kind !== SettlementKind::Scheduled) {
                throw self::refuse($event !== null
                    ? __('This event has nothing pending to settle.')
                    : __('Nobody has a balance to settle in the events whose upload closed.'));
            }

            $run = new SettlementRun;
            $run->forceFill([
                'kind' => $kind,
                'event_id' => $event?->id,
                'cutoff_at' => $cutoff,
                'created_by' => $admin?->id,
            ])->save();

            $fee = PlatformSetting::current();
            $payouts = 0;
            $amount = 0;
            $skipped = 0;

            foreach (self::people($entries) as ['person' => $person, 'entries' => $own, 'total' => $total, 'waits' => $waits]) {
                if ($waits !== []) {
                    $skipped++;

                    continue;
                }

                $payout = new Payout;
                $payout->forceFill([
                    'beneficiary_id' => $person->id,
                    'settlement_run_id' => $run->id,
                    'amount' => $total,
                    // Fijo al crearla: cambiar el porcentaje después no la toca (1.39).
                    'transfer_fee' => $fee->transferFee($total),
                    'method' => $person->payoutAccount->method,
                    'destination' => $person->payoutAccount->details,
                    'status' => PayoutStatus::Draft,
                    'created_by' => $admin?->id,
                ])->save();

                $this->saveLines($payout, $own);

                LedgerEntry::query()->whereKey($own->pluck('id')->all())->update([
                    'payout_id' => $payout->id,
                    'status' => LedgerEntryStatus::Available,
                    'updated_at' => now(),
                ]);

                $payouts++;
                $amount += $total;
            }

            if ($payouts === 0 && $kind !== SettlementKind::Scheduled) {
                throw self::refuse(__('Nobody can be settled yet: they still have to be verified or register their payout account.'));
            }

            $run->forceFill(['payouts_count' => $payouts, 'amount' => $amount, 'skipped_count' => $skipped])->save();

            return $run;
        });

        Log::notice('A settlement run was made.', [
            'run_id' => $run->id,
            'kind' => $kind->value,
            'admin_id' => $admin?->id,
            'event_id' => $event?->id,
            'payouts' => $run->payouts_count,
            'amount' => $run->amount,
            'skipped' => $run->skipped_count,
        ]);

        // A cada persona liquidada, su resumen en PDF (1.44); en la cola, tras guardar el corte.
        $run->payouts()->with('beneficiary')->each(function (Payout $payout): void {
            $payout->beneficiary->notify(new PayoutSettled($payout));
        });

        return $run;
    }

    /**
     * Las partes de fotógrafos y organizadores que entran a un corte: de
     * órdenes pagadas, de eventos cuya subida cerró hasta el corte, sin
     * liquidación y sin pagar. Con el evento y el tipo de ítem de cada una.
     *
     * @return Builder<LedgerEntry>
     */
    public static function payable(CarbonImmutable $cutoff, ?Event $event = null): Builder
    {
        return self::unsettled($event)
            ->join('event_rules', 'event_rules.event_id', '=', 'orders.event_id')
            ->where('event_rules.upload_deadline', '<=', $cutoff);
    }

    /**
     * Lo que se le debe a fotógrafos y organizadores y no está en ninguna
     * liquidación, con la subida abierta o cerrada.
     *
     * @return Builder<LedgerEntry>
     */
    public static function unsettled(?Event $event = null): Builder
    {
        return LedgerEntry::query()
            ->join('order_items', 'order_items.id', '=', 'ledger_entries.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('ledger_entries.beneficiary_type', [BeneficiaryType::Photographer, BeneficiaryType::Organizer])
            ->whereNotNull('ledger_entries.beneficiary_id')
            ->whereNull('ledger_entries.payout_id')
            ->where('ledger_entries.status', '!=', LedgerEntryStatus::Paid)
            ->where('orders.status', OrderStatus::Paid)
            ->when($event !== null, fn (Builder $query) => $query->where('orders.event_id', $event?->id))
            ->select([
                'ledger_entries.id',
                'ledger_entries.beneficiary_id',
                'ledger_entries.beneficiary_type',
                'ledger_entries.amount',
                'orders.event_id',
                'order_items.type as item_type',
            ]);
    }

    /**
     * Las partes de un corte, por persona: lo que se le debe, sus roles y
     * por qué espera, si espera. Lo usan el corte y su vista previa
     * (PreviewSettlement), para que no muestren cifras distintas. Quien no
     * suma más de cero no aparece.
     *
     * @param  Collection<int, LedgerEntry>  $entries  de payable()
     * @return Collection<int, array{person: User, entries: Collection<int, LedgerEntry>, total: int, roles: array<int, BeneficiaryType>, waits: list<string>}>
     */
    public static function people(Collection $entries): Collection
    {
        $people = User::query()
            ->whereKey($entries->pluck('beneficiary_id')->unique()->all())
            ->with(['photographerProfile', 'organizerProfile', 'payoutAccount'])
            ->get()
            ->keyBy('id');

        return $entries
            ->groupBy('beneficiary_id')
            ->filter(fn (Collection $own): bool => (int) $own->sum('amount') > 0)
            ->map(function (Collection $own, int|string $beneficiaryId) use ($people): array {
                /** @var User $person */
                $person = $people->get($beneficiaryId);
                $roles = $own->map(fn (LedgerEntry $entry): BeneficiaryType => $entry->beneficiary_type)->unique()->values()->all();

                return [
                    'person' => $person,
                    'entries' => $own,
                    'total' => (int) $own->sum('amount'),
                    'roles' => $roles,
                    'waits' => self::waits($person, $roles),
                ];
            })
            ->values();
    }

    /**
     * Por qué espera al siguiente corte: sin verificar en un rol del que se
     * le pagan partes (photographer, organizer) o sin cuenta de pago
     * (account). Vacío si se le liquida.
     *
     * @param  array<int, BeneficiaryType>  $roles
     * @return list<string>
     */
    public static function waits(User $user, array $roles): array
    {
        $waits = array_values(array_map(
            fn (BeneficiaryType $role): string => $role->value,
            array_filter($roles, fn (BeneficiaryType $role): bool => ! self::verified($user, [$role])),
        ));

        if ($user->payoutAccount === null) {
            $waits[] = 'account';
        }

        return $waits;
    }

    /**
     * Si está verificado en cada rol del que se le pagan partes: la
     * verificación comprueba que la cuenta de pago es suya (§2.2).
     *
     * @param  array<int, BeneficiaryType>  $roles
     */
    public static function verified(User $user, array $roles): bool
    {
        $user->loadMissing(['photographerProfile', 'organizerProfile']);

        foreach ($roles as $role) {
            $verified = match ($role) {
                BeneficiaryType::Photographer => (bool) $user->photographerProfile?->isVerified(),
                BeneficiaryType::Organizer => (bool) $user->organizerProfile?->isApproved(),
                BeneficiaryType::Platform => false,
            };

            if (! $verified) {
                return false;
            }
        }

        return true;
    }

    /**
     * El resumen de la liquidación: por evento y rol, las fotos y los
     * paquetes vendidos y el monto.
     *
     * @param  Collection<int, LedgerEntry>  $entries
     */
    private function saveLines(Payout $payout, Collection $entries): void
    {
        $now = now();

        $lines = $entries
            ->groupBy(fn (LedgerEntry $entry): string => $entry->getAttribute('event_id').'|'.$entry->beneficiary_type->value)
            ->map(fn (Collection $group): array => [
                'payout_id' => $payout->id,
                'event_id' => (int) $group->first()?->getAttribute('event_id'),
                'beneficiary_type' => $group->first()?->beneficiary_type->value,
                'photos' => $group->filter(fn (LedgerEntry $entry): bool => $entry->getAttribute('item_type') === OrderItemType::Photo->value)->count(),
                'packages' => $group->filter(fn (LedgerEntry $entry): bool => $entry->getAttribute('item_type') === OrderItemType::Package->value)->count(),
                'amount' => (int) $group->sum('amount'),
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        PayoutLine::query()->insert($lines);
    }

    /**
     * «Liquidar ahora» de un evento: con la subida cerrada, porque con ella
     * abierta otra foto cambiaría el reparto de los paquetes; con sus ventas
     * registradas y sus paquetes repartidos (aquí, si `sales:settle` no
     * alcanzó y las fotos terminaron de procesarse).
     *
     * @throws ValidationException
     */
    private function prepareEvent(Event $event): void
    {
        $event->loadMissing('rules');
        $closesAt = $event->uploadClosesAt();

        if ($closesAt === null || $closesAt->isFuture()) {
            throw self::refuse(__('The upload of this event is still open. You can settle it when it closes.'));
        }

        $unrecorded = Order::query()
            ->whereBelongsTo($event)
            ->where('status', OrderStatus::Paid)
            ->whereHas('items', fn (Builder $items) => $items->whereDoesntHave('entitlement'))
            ->exists();

        if ($unrecorded) {
            throw self::refuse(__('Some sales of this event are still being recorded. Try again in a few minutes.'));
        }

        $packages = OrderItem::query()
            ->where('type', OrderItemType::Package)
            ->whereNull('settled_at')
            ->whereHas('entitlement')
            ->whereHas('order', fn (Builder $order) => $order->whereBelongsTo($event)->where('status', OrderStatus::Paid))
            ->get();

        if ($packages->isEmpty()) {
            return;
        }

        if (! $this->settle->eventReady($event)) {
            throw self::refuse(__('The photos of this event are still being processed, so the packages are not split yet. Try again in a few minutes.'));
        }

        $packages->each(fn (OrderItem $item) => $this->settle->handle($item));
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['settlement' => $message]);
    }
}
