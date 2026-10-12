<?php

namespace App\Support;

use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Models\Entitlement;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Las fotos que un comprador puede descargar, con la fórmula de acceso
 * (docs/ESPECIFICACION.md §7, tarea 1.16): sus fotos sueltas y las que
 * cubren sus paquetes (PackagePhotos). Sirve a «Mis compras» y a la página
 * de una orden pagada, que solo da las de esa orden.
 */
final class PhotoAccess
{
    /**
     * Las fotos de esos derechos.
     *
     * @param  iterable<Entitlement>  $entitlements
     * @return Builder<Photo>
     */
    public static function of(iterable $entitlements): Builder
    {
        $photoIds = [];
        $packages = [];

        foreach ($entitlements as $entitlement) {
            if ($entitlement->type === OrderItemType::Photo) {
                $photoIds[] = (int) $entitlement->photo_id;
            } else {
                $packages[] = $entitlement;
            }
        }

        if ($photoIds === [] && $packages === []) {
            return Photo::query()->whereRaw('false');
        }

        return Photo::query()->where(function (Builder $access) use ($photoIds, $packages): void {
            // Una foto suelta pagada se entrega siempre: no depende de su estado.
            if ($photoIds !== []) {
                $access->orWhereIn('photos.id', $photoIds);
            }

            foreach ($packages as $package) {
                $access->orWhereIn('photos.id', PackagePhotos::of($package)->select('photos.id'));
            }
        });
    }

    /**
     * Las fotos que la cuenta compró, en todos sus eventos o en uno.
     *
     * @return Builder<Photo>
     */
    public static function forBuyer(User $buyer, ?int $eventId = null): Builder
    {
        return self::of(self::entitlements($buyer, $eventId)->get());
    }

    /**
     * Los derechos de la cuenta, en todos sus eventos o en uno. Solo los de
     * órdenes pagadas: una orden devuelta (1.18) ya no da acceso.
     *
     * @return Builder<Entitlement>
     */
    public static function entitlements(User $buyer, ?int $eventId = null): Builder
    {
        return Entitlement::query()
            ->where('buyer_id', $buyer->id)
            ->whereHas('orderItem.order', fn (Builder $order) => $order->where('status', OrderStatus::Paid))
            ->when($eventId !== null, fn (Builder $query) => $query->where('event_id', $eventId));
    }
}
