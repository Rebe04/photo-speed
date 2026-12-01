<?php

namespace App\Actions\Events;

use App\Enums\SalesOpening;
use App\Http\Requests\Organizer\EventRulesRequest;
use App\Models\Coupon;
use App\Models\Event;
use App\Support\BibNumber;
use App\Support\Deadline;

/**
 * Props del formulario de reglas (resources/js/pages/organizer/events/rules.tsx).
 */
class GetEventRulesFormData
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Event $event): array
    {
        $rules = $event->rules;

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'status' => $event->status->value,
                'eventDate' => $event->event_date->toDateString(),
                // ISO 8601; null si falta la hora de inicio.
                'startsAt' => $event->startsAt()?->toIso8601String(),
                // Sin dorsales no se pide su rango ni hay pestaña «Dorsales» (1.23).
                'usesBibs' => $event->uses_bibs,
                // Patrocinado: sin cupones (§3.6, 1.28).
                'sponsored' => $event->sponsored,
            ],
            'rules' => $rules === null ? null : [
                'photoPrice' => $rules->photo_price,
                'packagePrice' => $rules->package_price,
                'presalePackagePrice' => $rules->presale_package_price,
                // AAAA-MM-DDTHH:MM en hora de Colombia, para el campo
                // datetime-local; null: la preventa cierra con la subida.
                'presaleEndsAt' => $rules->presale_ends_at?->format(EventRulesRequest::DATETIME_LOCAL),
                'packageMinPhotos' => $rules->package_min_photos,
                'organizerFeeBps' => $rules->organizer_fee_bps,
                'maxSharedDiscountBps' => $rules->max_shared_discount_bps,
                'enrollmentMode' => $rules->enrollment_mode->value,
                'enrollmentDeadline' => $rules->enrollment_deadline?->toDateString(),
                'maxPhotographers' => $rules->max_photographers,
                'maxPhotosPerPhotographer' => $rules->max_photos_per_photographer,
                // El día (AAAA-MM-DD) y la hora (HH:MM, en hora de Colombia)
                // por separado; la hora es null si cubre el día entero (1.32).
                'uploadDeadline' => $rules->upload_deadline->toDateString(),
                'uploadDeadlineTime' => Deadline::timeOf($rules->upload_deadline),
                'salesEndAt' => $rules->sales_end_at?->toDateString(),
                'salesEndTime' => Deadline::timeOf($rules->sales_end_at),
                // Apertura de ventas (1.33): AAAA-MM-DDTHH:MM en hora de
                // Colombia para el campo datetime-local. Ya abiertas no se
                // cambia (salesOpeningLocked).
                'salesOpening' => $rules->sales_opening->value,
                'salesStartAt' => $rules->sales_start_at?->format(EventRulesRequest::DATETIME_LOCAL),
                'salesOpeningLocked' => $event->salesOpeningLocked(),
                // Con sus ceros («0001»): dicen las cifras de los dorsales (1.34).
                'bibMin' => $rules->bib_min !== null ? BibNumber::pad($rules->bib_min, $rules->bib_digits) : null,
                'bibMax' => $rules->bib_max,
                'watermarkText' => $rules->watermark_text,
                'guidelines' => $rules->guidelines,
            ],
            'fees' => [
                'platformFeeBps' => $event->platformFeeBps(),
                'maxOrganizerFeeBps' => $event->organizerFeeCapBps(),
                // El compartido del evento (§3.5, 1.27b) no toca la parte de la plataforma.
                'maxSharedDiscountBps' => min(Coupon::MAX_SHARED_BPS, 10_000 - $event->platformFeeBps()),
                // Publicado, la comisión de la plataforma ya no sigue a la global.
                'platformFeeLocked' => ! $event->isDraft(),
                'minimumPrices' => $event->minimumPrices(),
            ],
            // La tarjeta «Apertura de ventas» con el botón «Abrir ventas» (1.33).
            'salesOpening' => [
                'mode' => $event->salesOpening()->value,
                'opensAt' => $event->salesOpensAt()?->toIso8601String(),
                'opened' => $event->salesOpening() !== SalesOpening::Immediate && $event->salesOpen(),
                'canOpen' => ! $event->isDraft() && $event->salesOpening() !== SalesOpening::Immediate && ! $event->salesOpen(),
            ],
            'watermarkDefault' => (string) config('app.name'),
            // El cupo de fotógrafos no baja de los ya aprobados.
            'approvedPhotographers' => $event->approvedPhotographersCount(),
        ];
    }
}
