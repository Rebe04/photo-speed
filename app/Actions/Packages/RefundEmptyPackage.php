<?php

namespace App\Actions\Packages;

use App\Actions\Sales\SettlePackage;
use App\Enums\BeneficiaryType;
use App\Enums\LedgerEntryStatus;
use App\Enums\PackageResolution;
use App\Models\Entitlement;
use App\Models\LedgerEntry;
use App\Models\OrderItem;
use App\Support\PackagePhotos;
use App\Support\Revenue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Paso 3 del paquete sin fotos (docs/ESPECIFICACION.md §3.3, tarea 1.15b):
 * el comprador pide la devolución. Se le devuelve lo pagado menos la
 * comisión de la plataforma calculada sobre lo pagado; la de la pasarela la
 * asume la plataforma. El admin la hace a mano (1.18b).
 *
 * El libro se ajusta en el momento: la parte sin asignar de los fotógrafos
 * se quita, el organizador pierde la suya (una fila que resta) y la
 * plataforma queda con su comisión menos la de la pasarela. Así las partes
 * del ítem, la pasarela y la devolución suman lo que se cobró.
 *
 * El paquete devuelto ya no da acceso a ninguna foto (PackagePhotos).
 */
class RefundEmptyPackage
{
    public function __construct(
        private readonly SettlePackage $settle,
        private readonly ResolveEmptyPackage $resolve,
    ) {}

    /**
     * @return int lo que se le devuelve
     *
     * @throws ValidationException si ya se resolvió, pasó el plazo o ya tiene fotos
     */
    public function handle(Entitlement $entitlement): int
    {
        // Si aparecieron fotos suyas y sales:settle todavía no pasó, se
        // resuelve con ellas: ya no hay devolución (§3.3).
        if ($this->resolve->handle($entitlement, PackageResolution::Identified)) {
            throw self::photosFound();
        }

        return DB::transaction(function () use ($entitlement): int {
            $item = OrderItem::query()->whereKey($entitlement->order_item_id)->lockForUpdate()->firstOrFail();
            $entitlement = $item->entitlement()->with('event.rules')->firstOrFail();

            if (! ResolveEmptyPackage::open($entitlement)) {
                throw ResolveEmptyPackage::closed();
            }

            // Fotos que llegaron entre la revisión de arriba y el bloqueo: las reparte sales:settle.
            if (PackagePhotos::of($entitlement)->exists()) {
                throw self::photosFound();
            }

            $refund = Revenue::emptyPackageRefund($item->price, $entitlement->event->platformFeeBps());
            $entries = $item->ledgerEntries()->get();
            $gatewayFee = $item->price - (int) $entries->sum('amount');
            $platform = ($item->price - $refund) - $gatewayFee;

            $this->settle->pool($item)?->delete();

            $entries->where('beneficiary_type', BeneficiaryType::Organizer)
                ->groupBy('beneficiary_id')
                ->each(fn ($parts, $organizerId) => $this->record($item, BeneficiaryType::Organizer, (int) $organizerId, -(int) $parts->sum('amount'), $parts));

            $platformParts = $entries->where('beneficiary_type', BeneficiaryType::Platform);
            $this->record($item, BeneficiaryType::Platform, null, $platform - (int) $platformParts->sum('amount'), $platformParts);

            $entitlement->forceFill([
                'resolution' => PackageResolution::Refund,
                'resolved_at' => now(),
                'refund_amount' => $refund,
            ])->save();

            return $refund;
        });
    }

    private static function photosFound(): ValidationException
    {
        return ValidationException::withMessages([
            'package' => __('We found photos for your package, so it can no longer be refunded.'),
        ]);
    }

    /**
     * Un ajuste, si cambia algo. Rige desde ya: si la parte ya se liquidó,
     * se descuenta de la siguiente liquidación (1.18). Si la parte que ajusta
     * todavía no está disponible, el ajuste lo está a la vez que ella, para
     * que el saldo disponible no quede negativo mientras tanto (1.17).
     *
     * @param  Collection<int, LedgerEntry>  $adjusted
     */
    private function record(OrderItem $item, BeneficiaryType $type, ?int $beneficiaryId, int $amount, Collection $adjusted): void
    {
        if ($amount === 0) {
            return;
        }

        $availableAt = $adjusted->max('available_at');

        $item->ledgerEntries()->create([
            'beneficiary_type' => $type,
            'beneficiary_id' => $beneficiaryId,
            'amount' => $amount,
            'status' => LedgerEntryStatus::Pending,
            'available_at' => $availableAt !== null && $availableAt->isFuture() ? $availableAt : now(),
        ]);
    }
}
