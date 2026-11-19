<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EventPhotographerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscripción de un fotógrafo a un evento (docs/ESPECIFICACION.md §4.2).
 * La crean y la cambian solo las acciones de app/Actions/Enrollments.
 *
 * @property int $id
 * @property int $event_id
 * @property int $user_id
 * @property EnrollmentStatus $status
 * @property int $photos_count
 * @property CarbonImmutable|null $guidelines_accepted_at
 * @property int|null $shared_discount_bps el compartido del evento máximo que aceptó (§3.5, 1.27b)
 * @property CarbonImmutable|null $shared_discount_accepted_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read User $photographer
 */
class EventPhotographer extends Model
{
    /** @use HasFactory<EventPhotographerFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'photos_count' => 0,
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function photographer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isApproved(): bool
    {
        return $this->status === EnrollmentStatus::Approved;
    }

    /**
     * Si el evento tiene un compartido máximo mayor que el que aceptó (§3.5,
     * 1.27b): mientras no lo acepte, no sube fotos.
     */
    public function needsSharedDiscountAcceptance(): bool
    {
        $max = $this->event->rules?->max_shared_discount_bps;

        return $max !== null && ($this->shared_discount_bps ?? 0) < $max;
    }

    /**
     * Fotos que todavía puede subir: el máximo por fotógrafo del evento menos
     * las que ya confirmó. Null: sin límite.
     */
    public function photosLeft(): ?int
    {
        $max = $this->event->rules?->max_photos_per_photographer;

        return $max === null ? null : max(0, $max - $this->photos_count);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'photos_count' => 'integer',
            'guidelines_accepted_at' => 'datetime',
            'shared_discount_bps' => 'integer',
            'shared_discount_accepted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
