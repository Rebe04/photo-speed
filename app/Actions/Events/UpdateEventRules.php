<?php

namespace App\Actions\Events;

use App\Enums\EnrollmentMode;
use App\Enums\EnrollmentStatus;
use App\Enums\SalesOpening;
use App\Jobs\IdentifyBibsByFaceJob;
use App\Models\Event;
use App\Models\EventPhotographer;
use App\Models\EventRule;
use App\Models\PlatformSetting;
use App\Notifications\SharedDiscountRaised;
use App\Support\LedgerAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Guarda las reglas del evento. Mientras es borrador, copia la comisión
 * global de la plataforma; publicado, conserva la que quedó fija.
 *
 * Si activa o sube el compartido del evento máximo (§3.5, 1.27b), los
 * fotógrafos inscritos que aceptaron menos reciben un correo: mientras no
 * lo acepten, no suben fotos.
 */
class UpdateEventRules
{
    /**
     * @param  array{photo_price: int, package_price: int, presale_package_price: int|null, presale_ends_at: CarbonImmutable|null, package_min_photos: int, organizer_fee_bps: int, max_shared_discount_bps: int|null, enrollment_mode: EnrollmentMode, enrollment_deadline: CarbonImmutable|null, max_photographers: int|null, max_photos_per_photographer: int|null, upload_deadline: CarbonImmutable, sales_opening: SalesOpening, sales_start_at: CarbonImmutable|null, sales_end_at: CarbonImmutable|null, bib_min: int|null, bib_max: int|null, bib_digits: int|null, watermark_text: string|null, guidelines: string|null}  $data
     */
    public function handle(Event $event, array $data): EventRule
    {
        return DB::transaction(function () use ($event, $data): EventRule {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            $rules = $event->rules()->firstOrNew();
            $previousShared = $rules->max_shared_discount_bps;
            $rules->fill($data);
            $rangeChanged = $rules->exists && $rules->isDirty(['bib_min', 'bib_max', 'bib_digits']);

            if ($event->isDraft() || ! $rules->exists) {
                $rules->platform_fee_bps = PlatformSetting::current()->platform_fee_bps;
            }

            $rules->save();

            // Lo vendido entra al primer corte después del cierre nuevo (1.42).
            if ($rules->wasChanged('upload_deadline')) {
                LedgerAvailability::sync($event->setRelation('rules', $rules));
            }

            // Las lecturas de antes del rango nuevo (el «2026» del año en la
            // camiseta) se descartan o recuperan en la próxima vuelta.
            if ($rangeChanged) {
                $eventId = $event->id;
                DB::afterCommit(fn () => IdentifyBibsByFaceJob::request($eventId));
            }

            $shared = $rules->max_shared_discount_bps;

            if ($shared !== null && ($previousShared === null || $shared > $previousShared)) {
                // El organizador inscrito en su propio evento lo fijó él: queda aceptado.
                $event->enrollments()
                    ->where('user_id', $event->organizer_id)
                    ->update(['shared_discount_bps' => $shared, 'shared_discount_accepted_at' => now()]);

                $event->enrollments()
                    ->with('photographer')
                    ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
                    ->where(fn (Builder $query) => $query
                        ->whereNull('shared_discount_bps')
                        ->orWhere('shared_discount_bps', '<', $shared))
                    ->get()
                    ->each(fn (EventPhotographer $enrollment) => $enrollment->photographer->notify(new SharedDiscountRaised($event, $shared)));
            }

            return $rules;
        });
    }
}
