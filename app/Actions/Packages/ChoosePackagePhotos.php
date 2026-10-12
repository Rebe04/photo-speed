<?php

namespace App\Actions\Packages;

use App\Enums\PackageResolution;
use App\Models\Entitlement;
use App\Models\Photo;
use Illuminate\Validation\ValidationException;

/**
 * Paso 2 del paquete sin fotos (docs/ESPECIFICACION.md §3.3, tarea 1.15b):
 * el comprador elige hasta 20 fotos sin identificar del evento en las que
 * sale. Quedan en su paquete (`entitlement_photos`) y su reparto va a los
 * fotógrafos que las tomaron.
 */
class ChoosePackagePhotos
{
    public const int MAX_PHOTOS = 20;

    public function __construct(private readonly ResolveEmptyPackage $resolve) {}

    /**
     * @param  list<int>  $photoIds
     *
     * @throws ValidationException
     */
    public function handle(Entitlement $entitlement, array $photoIds): void
    {
        $photoIds = array_values(array_unique($photoIds));

        $this->resolve->handle($entitlement, PackageResolution::Photos, function (Entitlement $locked) use ($photoIds): void {
            // Una foto que alguien identificó mientras tanto ya no está sin identificar.
            $unidentified = Photo::query()->where('event_id', $locked->event_id)->unidentified()->whereKey($photoIds)->count();

            if ($photoIds === [] || count($photoIds) > self::MAX_PHOTOS || $unidentified !== count($photoIds)) {
                throw ValidationException::withMessages([
                    'photos' => __('Some photos are no longer unidentified. Review your choice and try again.'),
                ]);
            }

            $locked->photos()->attach($photoIds);
        });
    }
}
