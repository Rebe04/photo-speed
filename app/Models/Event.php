<?php

namespace App\Models;

use App\Enums\CoverStatus;
use App\Enums\EventStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Evento deportivo de un organizador (docs/ESPECIFICACION.md §4.1). El
 * slug lo calcula GenerateEventSlug y queda fijo al publicar.
 *
 * @property int $id
 * @property int $organizer_id
 * @property string $name
 * @property string $slug
 * @property int $sport_id
 * @property CarbonImmutable $event_date
 * @property string $city
 * @property string $venue
 * @property string|null $cover_path
 * @property int|null $cover_width
 * @property int|null $cover_height
 * @property string|null $cover_credit
 * @property CoverStatus|null $cover_status
 * @property string|null $cover_upload_path
 * @property EventStatus $status
 * @property CarbonImmutable|null $published_at
 * @property bool $has_minors
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $organizer
 * @property-read Sport $sport
 * @property-read EventRule|null $rules
 */
#[Fillable(['name', 'sport_id', 'event_date', 'city', 'venue', 'cover_credit', 'has_minors'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'has_minors' => false,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /**
     * @return BelongsTo<Sport, $this>
     */
    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    /**
     * @return HasOne<EventRule, $this>
     */
    public function rules(): HasOne
    {
        return $this->hasOne(EventRule::class);
    }

    public function isDraft(): bool
    {
        return $this->status === EventStatus::Draft;
    }

    /**
     * Comisión de la plataforma que aplica al evento: la global mientras es
     * borrador y, desde que se publica, la que quedó fija en sus reglas.
     */
    public function platformFeeBps(): int
    {
        return ! $this->isDraft() && $this->rules !== null
            ? $this->rules->platform_fee_bps
            : PlatformSetting::current()->platform_fee_bps;
    }

    /**
     * Tope de la comisión del organizador. Un evento publicado conserva la
     * que ya tenía aunque el admin baje el tope después.
     */
    public function organizerFeeCapBps(): int
    {
        $cap = PlatformSetting::current()->max_organizer_fee_bps;

        return $this->isDraft() ? $cap : max($cap, $this->rules->organizer_fee_bps ?? 0);
    }

    public function hasCover(): bool
    {
        return $this->cover_path !== null;
    }

    /**
     * Lo que falta para publicar, como claves de campo. Vacío: se puede.
     * Los datos básicos y las reglas ya se validan al guardarlos; aquí solo
     * queda que existan, más la portada con su crédito.
     *
     * @return list<'cover'|'cover_credit'|'rules'>
     */
    public function missingForPublication(): array
    {
        return array_values(array_filter([
            $this->hasCover() ? null : 'cover',
            filled($this->cover_credit) ? null : 'cover_credit',
            $this->rules()->exists() ? null : 'rules',
        ]));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'cover_status' => CoverStatus::class,
            'status' => EventStatus::class,
            'published_at' => 'datetime',
            'has_minors' => 'boolean',
        ];
    }
}
