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
 * @property CarbonImmutable|null $faces_erased_at cuándo el titular borró sus caras (1.11d): conserva su dorsal
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read Collection<int, FaceDetection> $faceDetections
 * @property-read Collection<int, OrderItem> $orderItems
 * @property-read Collection<int, Entitlement> $entitlements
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
     * Derechos de paquete con esta persona: los paquetes por cara y los
     * paquetes sin fotos que el selfie le unió (1.15b). Tampoco se borra.
     *
     * @return HasMany<Entitlement, $this>
     */
    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'faces_erased_at' => 'datetime',
        ];
    }
}
