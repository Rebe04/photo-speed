<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FacePersonFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una persona del evento: las caras que Rekognition da por iguales
 * (docs/ESPECIFICACION.md §5.1, tarea 1.11b).
 *
 * @property int $id
 * @property int $event_id
 * @property string|null $bib_number su dorsal según la 1.11c
 * @property string|null $assigned_bib_number el que le asignó el organizador o el admin (1.35): manda sobre lo leído
 * @property int|null $bib_assigned_by
 * @property CarbonImmutable|null $bib_assigned_at
 * @property CarbonImmutable|null $faces_erased_at cuándo el titular borró sus caras (1.11d): conserva su dorsal
 * @property int|null $split_from_id la persona de la que se separaron sus caras (1.37)
 * @property int|null $split_by
 * @property CarbonImmutable|null $split_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read User|null $bibAssigner
 * @property-read FacePerson|null $splitFrom
 * @property-read User|null $splitter
 * @property-read Collection<int, FacePerson> $splits
 * @property-read Collection<int, FaceDetection> $faceDetections
 * @property-read Collection<int, OrderItem> $orderItems
 */
class FacePerson extends Model
{
    /** @use HasFactory<FacePersonFactory> */
    use HasFactory;

    protected $table = 'face_people';

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Quien le asignó el dorsal (1.35).
     *
     * @return BelongsTo<User, $this>
     */
    public function bibAssigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bib_assigned_by');
    }

    /**
     * La persona de la que se separaron sus caras (1.37).
     *
     * @return BelongsTo<FacePerson, $this>
     */
    public function splitFrom(): BelongsTo
    {
        return $this->belongsTo(FacePerson::class, 'split_from_id');
    }

    /**
     * Quien la separó (1.37).
     *
     * @return BelongsTo<User, $this>
     */
    public function splitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'split_by');
    }

    /**
     * Las personas que se separaron de esta (1.37).
     *
     * @return HasMany<FacePerson, $this>
     */
    public function splits(): HasMany
    {
        return $this->hasMany(FacePerson::class, 'split_from_id');
    }

    /**
     * @return HasMany<FaceDetection, $this>
     */
    public function faceDetections(): HasMany
    {
        return $this->hasMany(FaceDetection::class);
    }

    /**
     * Paquetes por cara de esta persona (§3.3). Una persona con paquetes no
     * se borra aunque se quede sin caras (IndexFacesJob).
     *
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'faces_erased_at' => 'datetime',
            'bib_assigned_at' => 'datetime',
            'split_at' => 'datetime',
        ];
    }
}
