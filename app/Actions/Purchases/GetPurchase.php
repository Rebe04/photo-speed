<?php

namespace App\Actions\Purchases;

use App\Enums\OrderItemType;
use App\Models\Entitlement;
use App\Models\Photo;
use App\Support\BibNumber;
use App\Support\PackagePhotos;
use App\Support\PhotoAccess;
use App\Support\PurchasedPhoto;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lo comprado en un evento (docs/ESPECIFICACION.md §4.3, tarea 1.16): las
 * fotos que se pueden descargar y cómo va cada paquete. Lo usan «Mis
 * compras» (todos los derechos de la cuenta en el evento) y la orden pagada
 * (solo los de esa orden), cada una con su enlace de descarga.
 */
class GetPurchase
{
    /**
     * @param  Collection<int, Entitlement>  $entitlements  derechos de un mismo evento
     * @param  Closure(Photo): string  $downloadUrl
     * @return array{photos: list<array<string, mixed>>, packages: list<array<string, mixed>>}
     */
    public function handle(Collection $entitlements, Closure $downloadUrl): array
    {
        $entitlements->loadMissing(['orderItem', 'event.rules']);

        $photos = PhotoAccess::of($entitlements)
            ->with(['event:id,name', 'photographer.photographerProfile'])
            ->orderBy('taken_at')
            ->orderBy('id')
            ->get();

        return [
            'photos' => array_values($photos->map(fn (Photo $photo): array => PurchasedPhoto::present($photo, $downloadUrl($photo)))->all()),
            'packages' => array_values($entitlements
                ->where('type', OrderItemType::Package)
                ->sortBy('id')
                ->map(fn (Entitlement $package): array => $this->package($package))
                ->all()),
        ];
    }

    /**
     * Un paquete y cómo va:
     *
     * - `collecting`: la subida no ha cerrado (o el reparto todavía no
     *   corre), así que le siguen llegando fotos;
     * - `complete`: ya se repartió con sus fotos.
     *
     * @return array<string, mixed>
     */
    private function package(Entitlement $package): array
    {
        $state = $package->orderItem->settled_at === null ? 'collecting' : 'complete';

        return [
            'id' => $package->id,
            // Como se imprime en el evento («005», 1.34); solo se muestra.
            'bib' => $package->bib_number === null ? null : BibNumber::pad((int) $package->bib_number, $package->event->rules?->bib_digits),
            'state' => $state,
            'photoCount' => PackagePhotos::of($package)->count(),
            'uploadClosesAt' => $package->event->uploadClosesAt()?->toIso8601String(),
        ];
    }
}
