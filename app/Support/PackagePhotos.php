<?php

namespace App\Support;

use App\Enums\BibDetectionStatus;
use App\Enums\PackageResolution;
use App\Enums\PhotoStatus;
use App\Models\Entitlement;
use App\Models\FacePerson;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las fotos que cubre un paquete, con la fórmula de acceso
 * (docs/ESPECIFICACION.md §7): las del dorsal confirmado; las de la cara de
 * la persona, o las de su dorsal si ya lo tiene; y las copiadas a su
 * derecho (`entitlement_photos`). Solo las fotos listas.
 *
 * Un paquete sin fotos que se devolvió (1.15b) ya no cubre ninguna, tampoco
 * las de su dorsal que aparezcan después.
 */
final class PackagePhotos
{
    /**
     * @return Builder<Photo>
     */
    public static function of(Entitlement $entitlement): Builder
    {
        if ($entitlement->resolution === PackageResolution::Refund) {
            return Photo::query()->whereRaw('false');
        }

        return self::query($entitlement->event_id, $entitlement->bib_number, $entitlement->face_person_id, $entitlement->id);
    }

    /**
     * @return Builder<Photo>
     */
    public static function query(int $eventId, ?string $bib, ?int $personId, ?int $entitlementId = null): Builder
    {
        $photos = Photo::query()->where('event_id', $eventId)->where('status', PhotoStatus::Ready);

        if ($bib === null && $personId === null && $entitlementId === null) {
            return $photos->whereRaw('false');
        }

        $confirmed = fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Confirmed);

        return $photos->where(function (Builder $covered) use ($bib, $personId, $entitlementId, $confirmed): void {
            if ($bib !== null) {
                $covered->orWhereHas('bibDetections', fn (Builder $detections) => $confirmed($detections)->where('bib_number', $bib));
            }

            if ($personId !== null) {
                $covered
                    ->orWhereHas('faceDetections', fn (Builder $faces) => $faces->where('face_person_id', $personId))
                    ->orWhereHas('bibDetections', fn (Builder $detections) => $confirmed($detections)->whereIn(
                        'bib_number',
                        FacePerson::query()->select('bib_number')->whereKey($personId)->whereNotNull('bib_number'),
                    ));
            }

            if ($entitlementId !== null) {
                $covered->orWhereIn('id', DB::table('entitlement_photos')->select('photo_id')->where('entitlement_id', $entitlementId));
            }
        });
    }
}
