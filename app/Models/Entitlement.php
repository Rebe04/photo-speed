<?php

namespace App\Models;

use App\Enums\OrderItemType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Un derecho de descarga (docs/ESPECIFICACION.md §3.3 y §7, tarea 1.15):
 * uno por cada ítem de una orden pagada. Una foto suelta, o el paquete de
 * un dorsal o de una persona; qué fotos cubre un paquete lo dice la fórmula
 * de acceso (PackagePhotos). Nunca queda sin fotos: conserva las que
 * cubría al confirmar la orden (§3.3, 1.15c).
 *
 * @property int $id
 * @property int $buyer_id
 * @property string $buyer_email respaldo: el correo con el que se compró
 * @property int $event_id
 * @property OrderItemType $type
 * @property int|null $photo_id
 * @property string|null $bib_number
 * @property int|null $face_person_id
 * @property int $order_item_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $buyer
 * @property-read Event $event
 * @property-read Photo|null $photo
 * @property-read FacePerson|null $facePerson
 * @property-read OrderItem $orderItem
 * @property-read Collection<int, Photo> $photos
 */
#[Fillable(['buyer_id', 'buyer_email', 'event_id', 'type', 'photo_id', 'bib_number', 'face_person_id', 'order_item_id'])]
class Entitlement extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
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
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * Fotos que el paquete conserva aunque cambien sus dorsales o sus caras:
     * las que cubría al confirmar la orden (1.15c) y las de un paquete por
     * cara, copiadas antes de borrar sus caras (1.11d).
     *
     * @return BelongsToMany<Photo, $this>
     */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'entitlement_photos')->withTimestamps();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderItemType::class,
        ];
    }
}
