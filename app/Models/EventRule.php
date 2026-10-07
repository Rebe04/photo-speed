<?php

namespace App\Models;

use App\Enums\EnrollmentMode;
use Carbon\CarbonImmutable;
use Database\Factories\EventRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reglas de un evento (docs/ESPECIFICACION.md §3.1). La comisión de la
 * plataforma no la toca el organizador: UpdateEventRules la copia de
 * PlatformSetting mientras el evento es borrador y PublishEvent la fija.
 * Cuándo rige la preventa lo calcula Event (presaleStartsAt, presaleEndsAt).
 *
 * @property int $id
 * @property int $event_id
 * @property int $photo_price
 * @property int $package_price
 * @property int|null $presale_package_price
 * @property CarbonImmutable|null $presale_starts_at
 * @property CarbonImmutable|null $presale_ends_at
 * @property int $platform_fee_bps
 * @property int $organizer_fee_bps
 * @property int|null $max_photographers
 * @property int|null $max_photos_per_photographer
 * @property EnrollmentMode $enrollment_mode
 * @property CarbonImmutable|null $enrollment_deadline
 * @property CarbonImmutable $upload_deadline
 * @property CarbonImmutable|null $sales_end_at
 * @property int|null $bib_min
 * @property int|null $bib_max
 * @property bool $face_search_enabled
 * @property string|null $watermark_text
 * @property string|null $guidelines
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 */
#[Fillable([
    'photo_price', 'package_price', 'organizer_fee_bps',
    'presale_package_price', 'presale_starts_at', 'presale_ends_at',
    'max_photographers', 'max_photos_per_photographer', 'enrollment_mode', 'enrollment_deadline',
    'upload_deadline', 'sales_end_at', 'bib_min', 'bib_max',
    'watermark_text', 'guidelines',
])]
class EventRule extends Model
{
    /** @use HasFactory<EventRuleFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'face_search_enabled' => false,
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Texto de la marca de agua: el del organizador o, si no escribió
     * ninguno, el nombre de la plataforma.
     */
    public function watermark(): string
    {
        return filled($this->watermark_text) ? (string) $this->watermark_text : (string) config('app.name');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photo_price' => 'integer',
            'package_price' => 'integer',
            'presale_package_price' => 'integer',
            'presale_starts_at' => 'datetime',
            'presale_ends_at' => 'datetime',
            'platform_fee_bps' => 'integer',
            'organizer_fee_bps' => 'integer',
            'max_photographers' => 'integer',
            'max_photos_per_photographer' => 'integer',
            'enrollment_mode' => EnrollmentMode::class,
            'enrollment_deadline' => 'datetime',
            'upload_deadline' => 'datetime',
            'sales_end_at' => 'datetime',
            'bib_min' => 'integer',
            'bib_max' => 'integer',
            'face_search_enabled' => 'boolean',
        ];
    }
}
