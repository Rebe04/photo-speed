<?php

namespace Database\Factories;

use App\Enums\EnrollmentMode;
use App\Models\Event;
use App\Models\EventRule;
use App\Models\PlatformSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventRule>
 */
class EventRuleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'photo_price' => 12000,
            'package_price' => 45000,
            // Los tests venden paquetes con una sola foto; el mínimo de las
            // reglas (4 por defecto, 1.40) se prueba en PackageMinimumTest.
            'package_min_photos' => 1,
            'platform_fee_bps' => fn (): int => PlatformSetting::current()->platform_fee_bps,
            'organizer_fee_bps' => 500,
            'max_photographers' => null,
            'max_photos_per_photographer' => null,
            'enrollment_mode' => EnrollmentMode::Open,
            'upload_deadline' => fn (array $attributes): string => Event::query()->whereKey($attributes['event_id'])->firstOrFail()
                ->event_date->addDays(3)->endOfDay()->toDateTimeString(),
            'sales_end_at' => null,
            'bib_min' => null,
            'bib_max' => null,
            'watermark_text' => null,
            'guidelines' => null,
        ];
    }
}
