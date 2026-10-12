<?php

namespace App\Actions\Purchases;

use App\Actions\Packages\ResolveEmptyPackage;
use App\Enums\OrderItemType;
use App\Enums\PackageResolution;
use App\Models\Entitlement;
use App\Models\Photo;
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

        $photos = PhotoAccess::of($entitlements)->orderBy('taken_at')->orderBy('id')->get();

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
     * - `complete`: ya se repartió con sus fotos, o se resolvió con fotos;
     * - `empty`: quedó sin fotos y el comprador todavía puede resolverlo en
     *   su página (1.15b);
     * - `refunded` y `expired`: el paquete sin fotos se devolvió, o pasó el
     *   plazo sin resolverlo.
     *
     * @return array<string, mixed>
     */
    private function package(Entitlement $package): array
    {
        $state = match (true) {
            $package->resolution === PackageResolution::Refund => 'refunded',
            ResolveEmptyPackage::open($package) => 'empty',
            // Pasó el plazo, aunque `sales:settle` todavía no lo cierre.
            $package->resolution === PackageResolution::Expired, $package->isAwaitingPhotos() => 'expired',
            $package->orderItem->settled_at === null => 'collecting',
            default => 'complete',
        };

        return [
            'id' => $package->id,
            'bib' => $package->bib_number,
            'state' => $state,
            'photoCount' => PackagePhotos::of($package)->count(),
            'uploadClosesAt' => $package->event->uploadClosesAt()?->toIso8601String(),
            'refundAmount' => $package->refund_amount,
            // La página del paquete sin fotos, mientras se puede resolver.
            'url' => $state === 'empty' ? route('packages.show', $package) : null,
        ];
    }
}
