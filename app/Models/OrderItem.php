<?php

namespace App\Models;

use App\Enums\OrderItemType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Un ítem de la orden (docs/ESPECIFICACION.md §3.3 y §7): una foto suelta,
 * o el paquete de un dorsal o de una persona (por cara), nunca los dos.
 *
 * @property int $id
 * @property int $order_id
 * @property OrderItemType $type
 * @property int|null $photo_id
 * @property string|null $bib_number
 * @property int|null $face_person_id
 * @property int $price pesos colombianos enteros, el del momento de la orden
 * @property int $discount su parte del descuento de la orden (§3.5, 1.27): se cobra `price - discount`
 * @property int $organizer_cost lo que el organizador puso del descuento, frente a su parte a precio completo (1.27b)
 * @property int $photographers_cost lo que pusieron los fotógrafos, frente a su parte a precio completo (1.27b)
 * @property CarbonImmutable|null $settled_at paquete: cuándo se repartió entre sus fotógrafos (§3.3)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 * @property-read Photo|null $photo
 * @property-read FacePerson|null $facePerson
 * @property-read Entitlement|null $entitlement
 * @property-read Collection<int, LedgerEntry> $ledgerEntries
 * @property-read Collection<int, PackageSnapshot> $snapshots
 * @property-read Collection<int, Photo> $photos
 */
#[Fillable(['type', 'photo_id', 'bib_number', 'face_person_id', 'price', 'discount'])]
class OrderItem extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'discount' => 0,
        'organizer_cost' => 0,
        'photographers_cost' => 0,
    ];

    /**
     * Lo que se cobra por el ítem: su precio menos su parte del descuento.
     */
    public function charged(): int
    {
        return $this->price - $this->discount;
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }

    /**
     * @return BelongsTo<FacePerson, $this>
     */
    public function facePerson(): BelongsTo
    {
        return $this->belongsTo(FacePerson::class);
    }

    /**
     * El derecho de descarga, desde que se pagó (1.15).
     *
     * @return HasOne<Entitlement, $this>
     */
    public function entitlement(): HasOne
    {
        return $this->hasOne(Entitlement::class);
    }

    /**
     * Sus partes en el libro contable (1.15).
     *
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * Paquete: las fotos con que se repartió (1.15).
     *
     * @return HasMany<PackageSnapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(PackageSnapshot::class);
    }

    /**
     * Paquete: las fotos que cubría al confirmar la orden (§3.3, 1.15c). Al
     * pagarse pasan al derecho, para que el comprador las conserve aunque
     * después cambien sus dorsales o sus caras.
     *
     * @return BelongsToMany<Photo, $this>
     */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'order_item_photos')->withTimestamps();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderItemType::class,
            'price' => 'integer',
            'discount' => 'integer',
            'organizer_cost' => 'integer',
            'photographers_cost' => 'integer',
            'settled_at' => 'datetime',
        ];
    }
}
