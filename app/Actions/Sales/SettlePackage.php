<?php

namespace App\Actions\Sales;

use App\Enums\BeneficiaryType;
use App\Enums\OrderItemType;
use App\Enums\PhotoStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\OrderItem;
use App\Models\Photo;
use App\Support\PackagePhotos;
use App\Support\Revenue;
use Illuminate\Support\Facades\DB;

/**
 * Reparte la parte de los fotógrafos de un paquete (docs/ESPECIFICACION.md
 * §3.2 y §3.3, tarea 1.15) con las fotos que cubre al cerrar la subida, sin
 * importar cuándo se compró ni cuándo se subieron: cada fotógrafo recibe en
 * proporción a las fotos que aportó. Las fotos quedan en `package_snapshots`
 * y la fila sin asignar se cambia por una por fotógrafo. Lo que sobra del
 * redondeo es de la plataforma.
 *
 * Un paquete sin fotos queda repartido con su parte sin asignar: es el caso
 * del selfie, las fotos sin identificar o la devolución (1.15b).
 *
 * Corre las veces que sea: un paquete ya repartido no se toca.
 */
class SettlePackage
{
    /**
     * Si la subida cerró hace más que esto, se reparte aunque el evento
     * tenga fotos a medio procesar: un job atascado no retiene el dinero de
     * los demás.
     */
    public const int MAX_WAIT_HOURS = 24;

    public function handle(OrderItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ($item->type !== OrderItemType::Package || $item->settled_at !== null || $item->entitlement === null) {
                return;
            }

            $photos = PackagePhotos::of($item->entitlement)->get(['id', 'photographer_id']);

            $item->snapshots()->createMany($photos->map(fn (Photo $photo): array => [
                'photo_id' => $photo->id,
                'photographer_id' => $photo->photographer_id,
            ])->all());

            $item->forceFill(['settled_at' => now()])->save();

            /** @var LedgerEntry|null $pool */
            $pool = $item->ledgerEntries()
                ->where('beneficiary_type', BeneficiaryType::Photographer)
                ->whereNull('beneficiary_id')
                ->first();

            if ($pool === null || $photos->isEmpty()) {
                return;
            }

            ['shares' => $shares, 'residue' => $residue] = Revenue::byPhotos($pool->amount, $photos->countBy('photographer_id')->all());

            foreach ($shares as $photographerId => $amount) {
                if ($amount > 0) {
                    $item->ledgerEntries()->create([
                        'beneficiary_type' => BeneficiaryType::Photographer,
                        'beneficiary_id' => $photographerId,
                        'amount' => $amount,
                        'status' => $pool->status,
                        'available_at' => $pool->available_at,
                    ]);
                }
            }

            if ($residue > 0) {
                $this->addToPlatform($item, $residue, $pool);
            }

            $pool->delete();
        });
    }

    /**
     * Si ya se puede repartir el paquete de este evento: la subida cerró y
     * sus fotos terminaron de procesarse, con sus dorsales y sus caras
     * identificados. Si no, una foto subida justo antes del cierre que
     * todavía no tiene su dorsal quedaría fuera del reparto. Pasado
     * MAX_WAIT_HOURS del cierre, se reparte de todas formas.
     */
    public function eventReady(Event $event): bool
    {
        $closesAt = $event->uploadClosesAt();

        if ($closesAt === null || $closesAt->isFuture()) {
            return false;
        }

        if ($closesAt->addHours(self::MAX_WAIT_HOURS)->isPast()) {
            return true;
        }

        $processing = Photo::query()
            ->whereBelongsTo($event)
            ->where(fn ($photos) => $photos
                ->whereIn('status', [PhotoStatus::Uploaded, PhotoStatus::Processed])
                ->when(! $event->facesDeleted(), fn ($query) => $query->orWhere(fn ($ready) => $ready
                    ->where('status', PhotoStatus::Ready)
                    ->whereNull('faces_indexed_at'))))
            ->exists();

        $identifying = $event->bibs_identification_requested_at !== null
            && ($event->bibs_identified_at === null || $event->bibs_identified_at->lessThan($event->bibs_identification_requested_at));

        return ! $processing && ! $identifying;
    }

    private function addToPlatform(OrderItem $item, int $amount, LedgerEntry $pool): void
    {
        $platform = $item->ledgerEntries()->where('beneficiary_type', BeneficiaryType::Platform)->first();

        if ($platform !== null) {
            $platform->increment('amount', $amount);

            return;
        }

        $item->ledgerEntries()->create([
            'beneficiary_type' => BeneficiaryType::Platform,
            'amount' => $amount,
            'status' => $pool->status,
            'available_at' => $pool->available_at,
        ]);
    }
}
