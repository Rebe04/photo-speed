<?php

namespace App\Models;

use App\Enums\EnrollmentMode;
use App\Enums\SalesOpening;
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
 * Cuándo rige la preventa lo calcula Event (isPresaleOpen): el organizador
 * pone su precio (1.15c) y, si quiere, la hora en que cierra (1.21).
 *
 * @property int $id
 * @property int $event_id
 * @property int $photo_price
 * @property int $package_price
 * @property int|null $presale_package_price
 * @property CarbonImmutable|null $presale_ends_at cierre de la preventa que fijó el organizador; null: con la subida (1.21)
 * @property int $package_min_photos fotos que el paquete tiene que cubrir para venderse (1.40); ver Event::packageMinPhotosAt()
 * @property int $platform_fee_bps
 * @property int $organizer_fee_bps
 * @property int|null $max_shared_discount_bps el compartido del evento máximo (§3.5, 1.27b); null: sin él
 * @property int|null $max_photographers
 * @property int|null $max_photos_per_photographer
 * @property EnrollmentMode $enrollment_mode
 * @property CarbonImmutable|null $enrollment_deadline
 * @property CarbonImmutable $upload_deadline
 * @property SalesOpening $sales_opening cuándo abren las ventas (1.33)
 * @property CarbonImmutable|null $sales_start_at la hora programada o en que se abrieron; null: manual sin abrir
 * @property CarbonImmutable|null $sales_opening_reminded_at cuándo se avisó al organizador que no ha abierto las ventas
 * @property CarbonImmutable|null $sales_end_at
 * @property int|null $bib_min
 * @property int|null $bib_max
 * @property int|null $bib_digits cifras de cada dorsal si el primero se escribió con ceros («0001»: 4); null: sin ceros (1.34)
 * @property string|null $watermark_text
 * @property string|null $guidelines
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 */
#[Fillable([
    'photo_price', 'package_price', 'organizer_fee_bps', 'max_shared_discount_bps',
    'presale_package_price', 'presale_ends_at', 'package_min_photos',
    'max_photographers', 'max_photos_per_photographer', 'enrollment_mode', 'enrollment_deadline',
    'upload_deadline', 'sales_opening', 'sales_start_at', 'sales_end_at', 'bib_min', 'bib_max',
    'bib_digits', 'watermark_text', 'guidelines',
])]
class EventRule extends Model
{
    /** @use HasFactory<EventRuleFactory> */
    use HasFactory;

    /**
     * Igual que el valor por defecto de las columnas: sin elegir, las ventas
     * abren como siempre (1.33) y el paquete pide 4 fotos (1.40).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sales_opening' => 'immediate',
        'package_min_photos' => self::DEFAULT_PACKAGE_MIN_PHOTOS,
    ];

    /** Desde 4 fotos el paquete ya es un ahorro claro frente a las sueltas (1.40). */
    public const int DEFAULT_PACKAGE_MIN_PHOTOS = 4;

    /** El tope del campo en las reglas. */
    public const int MAX_PACKAGE_MIN_PHOTOS = 20;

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
            'presale_ends_at' => 'datetime',
            'package_min_photos' => 'integer',
            'platform_fee_bps' => 'integer',
            'organizer_fee_bps' => 'integer',
            'max_shared_discount_bps' => 'integer',
            'max_photographers' => 'integer',
            'max_photos_per_photographer' => 'integer',
            'enrollment_mode' => EnrollmentMode::class,
            'enrollment_deadline' => 'datetime',
            'upload_deadline' => 'datetime',
            'sales_opening' => SalesOpening::class,
            'sales_start_at' => 'datetime',
            'sales_opening_reminded_at' => 'datetime',
            'sales_end_at' => 'datetime',
            'bib_min' => 'integer',
            'bib_max' => 'integer',
            'bib_digits' => 'integer',
        ];
    }
}
