<?php

namespace App\Actions\Packages;

use App\Enums\PackageResolution;
use App\Models\Entitlement;
use App\Models\FacePerson;
use Illuminate\Validation\ValidationException;

/**
 * Paso 1 del paquete sin fotos (docs/ESPECIFICACION.md §3.3, tarea 1.15b):
 * el comprador confirma que la persona que encontró su selfie es él. Su
 * persona queda unida al paquete, que cubre desde ahí las fotos de su cara
 * y las de su dorsal si lo tiene, también las que se registren después.
 */
class ConfirmPackageSelfie
{
    public function __construct(private readonly ResolveEmptyPackage $resolve) {}

    /**
     * @param  FacePerson|null  $person  la de su búsqueda por selfie (GetSelfieResults::person)
     *
     * @throws ValidationException
     */
    public function handle(Entitlement $entitlement, ?FacePerson $person): void
    {
        if ($person === null || $person->event_id !== $entitlement->event_id) {
            throw ValidationException::withMessages([
                'package' => __('Your selfie search expired. Search again with your selfie.'),
            ]);
        }

        // Un paquete por cara que quedó sin fotos (borró sus caras antes de
        // pagar, §3.3) cambia su persona sin fotos por la que encontró el selfie.
        $this->resolve->handle($entitlement, PackageResolution::Selfie, function (Entitlement $locked) use ($person): void {
            $locked->forceFill(['face_person_id' => $person->id])->save();
        });
    }
}
