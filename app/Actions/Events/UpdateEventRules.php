<?php

namespace App\Actions\Events;

use App\Enums\EnrollmentMode;
use App\Models\Event;
use App\Models\EventRule;
use App\Models\PlatformSetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Guarda las reglas del evento. Mientras es borrador, copia la comisión
 * global de la plataforma; publicado, conserva la que quedó fija.
 */
class UpdateEventRules
{
    /**
     * @param  array{photo_price: int, package_price: int, presale_package_price: int|null, presale_starts_at: CarbonImmutable|null, presale_ends_at: CarbonImmutable|null, organizer_fee_bps: int, enrollment_mode: EnrollmentMode, enrollment_deadline: CarbonImmutable|null, max_photographers: int|null, max_photos_per_photographer: int|null, upload_deadline: CarbonImmutable, sales_end_at: CarbonImmutable|null, bib_min: int|null, bib_max: int|null, watermark_text: string|null, guidelines: string|null}  $data
     */
    public function handle(Event $event, array $data): EventRule
    {
        return DB::transaction(function () use ($event, $data): EventRule {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);

            $rules = $event->rules()->firstOrNew();
            $rules->fill($data);

            if ($event->isDraft() || ! $rules->exists) {
                $rules->platform_fee_bps = PlatformSetting::current()->platform_fee_bps;
            }

            $rules->save();

            return $rules;
        });
    }
}
