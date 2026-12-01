<?php

namespace App\Enums;

use App\Models\OrderItem;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

/**
 * Apartados de la identificación de dorsales (docs/ESPECIFICACION.md §5,
 * tarea 1.11). Los tres primeros son las fotos pendientes.
 *
 * - SoldBibs: las de Suggested con una sugerencia de un dorsal que alguien ya
 *   compró en paquete (orden pagada): al confirmarla, la foto le llega a ese
 *   comprador. Se resuelven antes que las demás.
 * - Suggested: con alguna lectura dudosa del OCR (o puesta a mano) por
 *   resolver, también si ya tienen otro dorsal confirmado: una foto puede
 *   tener a varios competidores.
 * - FaceSuggested: solo con dorsales que sugirió la cara (1.11c). Desde la
 *   1.36 no frenan la venta, porque quien compra elige su cara: van aparte
 *   para que no tapen las lecturas del OCR.
 * - Unsuggested: no identificadas sin nada que resolver (el OCR no leyó nada,
 *   o ya se rechazó lo que sugirió).
 * - WithoutBib: no identificadas que alguien marcó como revisadas sin dorsal visible.
 * - All: todas las fotos listas, también las identificadas, para corregirlas.
 * - Assigned: no son fotos sino las personas con un dorsal asignado a mano
 *   (1.35), para deshacerlo. Las arma GetBibReview.
 */
enum BibReviewFilter: string
{
    case SoldBibs = 'sold-bibs';
    case Suggested = 'suggested';
    case FaceSuggested = 'face-suggested';
    case Unsuggested = 'unsuggested';
    case WithoutBib = 'without-bib';
    case All = 'all';
    case Assigned = 'assigned';

    /**
     * @param  Builder<Photo>  $query
     */
    public function apply(Builder $query): void
    {
        $suggested = fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Suggested);
        $read = fn (Builder $detections) => $suggested($detections)->where('source', '!=', BibDetectionSource::Face);
        $byFace = fn (Builder $detections) => $suggested($detections)->where('source', BibDetectionSource::Face);

        match ($this) {
            self::SoldBibs => $query->where('status', PhotoStatus::Ready)->whereHas(
                'bibDetections',
                fn (Builder $detections) => $suggested($detections)->whereIn('bib_number', self::soldBibNumbers()->whereColumn('orders.event_id', 'photos.event_id')),
            ),
            self::Suggested => $query->where('status', PhotoStatus::Ready)->whereHas('bibDetections', $read),
            self::FaceSuggested => $query->where('status', PhotoStatus::Ready)->whereHas('bibDetections', $byFace)->whereDoesntHave('bibDetections', $read),
            self::Unsuggested => $query->pendingBibReview()->whereDoesntHave('bibDetections', $suggested),
            self::WithoutBib => $query->unidentified()->whereNotNull('bibs_reviewed_at'),
            self::All => $query->where('status', PhotoStatus::Ready),
            // Personas, no fotos.
            self::Assigned => $query->whereRaw('false'),
        };
    }

    /**
     * Los dorsales comprados en paquete en órdenes pagadas, sin filtrar por
     * evento: quien la usa le pone el evento. Una orden reembolsada o sin
     * pagar no cuenta, y un paquete por cara no tiene dorsal.
     *
     * @return Builder<OrderItem>
     */
    public static function soldBibNumbers(): Builder
    {
        return OrderItem::query()
            ->select('order_items.bib_number')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', OrderStatus::Paid)
            ->where('order_items.type', OrderItemType::Package)
            ->whereNotNull('order_items.bib_number');
    }
}
