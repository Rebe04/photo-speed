<?php

namespace App\Support;

use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use App\Models\Entitlement;
use App\Models\FacePerson;
use App\Models\Photo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las fotos que cubre un paquete, con la fórmula de acceso
 * (docs/ESPECIFICACION.md §7): las del dorsal confirmado o, en el paquete de
 * una persona, las de su cara y las de su dorsal leído sin cara (1.36); y las copiadas a su
 * derecho (`entitlement_photos`): las que cubría al confirmar la orden
 * (1.15c) y las de un paquete por cara antes de borrar las caras (1.11d).
 * Solo las fotos listas y, en un paquete ya comprado, las que se ocultaron
 * después de comprarlo: quien la compró la conserva (1.19b).
 */
final class PackagePhotos
{
    /**
     * @return Builder<Photo>
     */
    public static function of(Entitlement $entitlement): Builder
    {
        return self::query($entitlement->event_id, $entitlement->bib_number, $entitlement->face_person_id, $entitlement->id, $entitlement->created_at);
    }

    /**
     * @return Builder<Photo>
     */
    public static function query(int $eventId, ?string $bib, ?int $personId, ?int $entitlementId = null, ?CarbonInterface $boughtAt = null): Builder
    {
        $photos = Photo::query()->where('event_id', $eventId)->where(fn (Builder $status) => $status
            ->where('status', PhotoStatus::Ready)
            ->when($boughtAt !== null, fn (Builder $bought) => $bought->orWhere(fn (Builder $hidden) => $hidden
                ->where('status', PhotoStatus::Hidden)
                ->where('hidden_at', '>', $boughtAt))));

        if ($bib === null && $personId === null && $entitlementId === null) {
            return $photos->whereRaw('false');
        }

        $confirmed = fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Confirmed);

        return $photos->where(function (Builder $covered) use ($bib, $personId, $entitlementId, $confirmed): void {
            // El paquete del dorsal, en un evento sin caras (o de antes de la 1.36).
            if ($bib !== null && $personId === null) {
                $covered->orWhereHas('bibDetections', fn (Builder $detections) => $confirmed($detections)->where('bib_number', $bib));
            }

            // El de una persona (1.36): las fotos de su cara y las de su
            // dorsal leído sin ninguna cara (de espalda, de lejos). Nunca
            // las de su número unido a la cara de otro: en una foto de grupo
            // pueden ser de otra persona. Su dorsal es el que eligió al
            // comprar o, sin él, el que la cara le dio a la persona.
            if ($personId !== null) {
                $covered
                    ->orWhereHas('faceDetections', fn (Builder $faces) => $faces->where('face_person_id', $personId))
                    ->orWhereHas('bibDetections', fn (Builder $detections) => $confirmed($detections)
                        ->whereNull('face_detection_id')
                        ->when(
                            $bib !== null,
                            fn (Builder $theirs) => $theirs->where('bib_number', $bib),
                            fn (Builder $theirs) => $theirs->whereIn(
                                'bib_number',
                                FacePerson::query()->select('bib_number')->whereKey($personId)->whereNotNull('bib_number'),
                            ),
                        ));
            }

            if ($entitlementId !== null) {
                $covered->orWhereIn('id', DB::table('entitlement_photos')->select('photo_id')->where('entitlement_id', $entitlementId));
            }
        });
    }
}
