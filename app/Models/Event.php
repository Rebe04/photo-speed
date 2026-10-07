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

    public function isDraft(): bool
    {
        return $this->status === EventStatus::Draft;
    }

    public function hasCover(): bool
    {
        return $this->cover_path !== null;
    }

    /**
     * Lo que falta para publicar, como claves de campo. Vacío: se puede.
     * Los datos básicos ya son obligatorios al guardar; aquí solo queda la
     * portada con su crédito. Las reglas del evento se suman en la 1.5.
     *
     * @return list<'cover'|'cover_credit'>
     */
    public function missingForPublication(): array
    {
        return array_values(array_filter([
            $this->hasCover() ? null : 'cover',
            filled($this->cover_credit) ? null : 'cover_credit',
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
