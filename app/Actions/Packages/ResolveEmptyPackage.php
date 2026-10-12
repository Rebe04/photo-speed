<?php

namespace App\Actions\Packages;

use App\Actions\Sales\SettlePackage;
use App\Enums\PackageResolution;
use App\Models\Entitlement;
use App\Models\OrderItem;
use App\Support\PackagePhotos;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Resuelve con fotos un paquete que quedó sin fotos al repartirse
 * (docs/ESPECIFICACION.md §3.3, tarea 1.15b): con la persona del selfie,
 * con las fotos sin identificar que eligió el comprador, o con las de su
 * dorsal que aparecieron después. Reparte la parte de los fotógrafos con
 * las fotos que cubre el paquete en ese momento, como al cerrar la subida.
 *
 * Una sola vez y dentro del plazo: lo que se eligió ya no cambia, porque el
 * dinero quedó repartido.
 */
class ResolveEmptyPackage
{
    public function __construct(private readonly SettlePackage $settle) {}

    /**
     * @param  (Closure(Entitlement): void)|null  $attach  lo que el comprador une al paquete antes de repartir
     * @return bool si se resolvió; sin `$attach`, false si el paquete todavía no cubre ninguna foto
     *
     * @throws ValidationException si el comprador ya no puede resolverlo, o lo que unió no cubre ninguna foto
     */
    public function handle(Entitlement $entitlement, PackageResolution $resolution, ?Closure $attach = null): bool
    {
        return DB::transaction(function () use ($entitlement, $resolution, $attach): bool {
            $item = OrderItem::query()->whereKey($entitlement->order_item_id)->lockForUpdate()->firstOrFail();
            $entitlement = $item->entitlement()->with('event.rules')->firstOrFail();

            if (! self::open($entitlement)) {
                return $attach === null ? false : throw self::closed();
            }

            if ($attach !== null) {
                $attach($entitlement);
            }

            $photos = PackagePhotos::of($entitlement)->get(['id', 'photographer_id']);

            if ($photos->isEmpty()) {
                // Lo que se unió se deshace con la transacción.
                return $attach === null ? false : throw ValidationException::withMessages([
                    'package' => __('We did not find photos for your package. Try another step.'),
                ]);
            }

            $this->settle->distribute($item, $photos);
            $entitlement->forceFill(['resolution' => $resolution, 'resolved_at' => now()])->save();

            return true;
        });
    }

    /**
     * Si el comprador todavía puede resolverlo: el paquete sigue sin fotos y
     * no ha pasado el plazo.
     */
    public static function open(Entitlement $entitlement): bool
    {
        $deadline = $entitlement->event->emptyPackageDeadline();

        return $deadline !== null && $deadline->isFuture() && $entitlement->isAwaitingPhotos();
    }

    public static function closed(): ValidationException
    {
        return ValidationException::withMessages([
            'package' => __('This package was already resolved or its deadline passed.'),
        ]);
    }
}
