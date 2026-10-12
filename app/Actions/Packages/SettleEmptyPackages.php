<?php

namespace App\Actions\Packages;

use App\Actions\Sales\SettlePackage;
use App\Enums\PackageResolution;
use App\Models\Entitlement;
use App\Models\OrderItem;
use App\Support\PackagePhotos;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lo que `sales:settle` hace con los paquetes que quedaron sin fotos
 * (docs/ESPECIFICACION.md §3.3, tarea 1.15b):
 *
 * - Si dentro del plazo aparecen fotos de su dorsal o de su persona (el
 *   organizador identificó una foto, la cara confirmó el dorsal), se
 *   resuelve solo y se reparte con ellas. Ya no se ofrece la devolución.
 * - Si pasa el plazo sin resolverse, el comprador pierde el derecho a la
 *   devolución y la parte de los fotógrafos va a la plataforma: ningún
 *   fotógrafo aportó fotos. Al cerrarlo se buscan fotos una última vez,
 *   para las que aparecieron entre la última pasada y el plazo. Lo que
 *   aparezca después sigue en su paquete, pero no cambia el reparto.
 */
class SettleEmptyPackages
{
    public function __construct(
        private readonly ResolveEmptyPackage $resolve,
        private readonly SettlePackage $settle,
    ) {}

    /**
     * @return array{identified: int, expired: int}
     */
    public function handle(): array
    {
        $identified = 0;
        $expired = 0;

        Entitlement::query()
            ->awaitingPhotos()
            ->with('event.rules')
            ->eachById(function (Entitlement $entitlement) use (&$identified, &$expired): void {
                try {
                    if (ResolveEmptyPackage::open($entitlement)) {
                        $this->resolve->handle($entitlement, PackageResolution::Identified) && $identified++;
                    } elseif ($entitlement->event->emptyPackageDeadline()?->isPast()) {
                        match ($this->expire($entitlement)) {
                            PackageResolution::Identified => $identified++,
                            PackageResolution::Expired => $expired++,
                            default => null,
                        };
                    }
                } catch (Throwable $exception) {
                    // Uno que falla no detiene los demás.
                    report($exception);
                }
            });

        return ['identified' => $identified, 'expired' => $expired];
    }

    /**
     * Cierra el paquete al vencer su plazo. Antes busca fotos: unas que
     * aparecieron en los últimos minutos del plazo, después de la pasada
     * anterior de sales:settle (cada 10 minutos), se reparten entre sus
     * fotógrafos. En la duda, el dinero va a quien tomó la foto.
     *
     * @return PackageResolution|null cómo quedó, o null si ya no estaba por vencer
     */
    private function expire(Entitlement $entitlement): ?PackageResolution
    {
        return DB::transaction(function () use ($entitlement): ?PackageResolution {
            $item = OrderItem::query()->whereKey($entitlement->order_item_id)->lockForUpdate()->firstOrFail();
            $entitlement = $item->entitlement()->with('event.rules')->firstOrFail();

            if (! $entitlement->isAwaitingPhotos() || ! $entitlement->event->emptyPackageDeadline()?->isPast()) {
                return null;
            }

            $photos = PackagePhotos::of($entitlement)->get(['id', 'photographer_id']);

            if ($photos->isNotEmpty()) {
                $this->settle->distribute($item, $photos);
                $entitlement->forceFill(['resolution' => PackageResolution::Identified, 'resolved_at' => now()])->save();

                return PackageResolution::Identified;
            }

            $pool = $this->settle->pool($item);

            if ($pool !== null) {
                $this->settle->addToPlatform($item, $pool->amount, $pool);
                $pool->delete();
            }

            $entitlement->forceFill(['resolution' => PackageResolution::Expired, 'resolved_at' => now()])->save();

            return PackageResolution::Expired;
        });
    }
}
