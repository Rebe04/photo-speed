<?php

namespace App\Models;

use App\Enums\OrderItemType;
use App\Enums\PackageResolution;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Un derecho de descarga (docs/ESPECIFICACION.md §3.3 y §7, tarea 1.15):
 * uno por cada ítem de una orden pagada. Una foto suelta, o el paquete de
 * un dorsal o de una persona; qué fotos cubre un paquete lo dice la fórmula
 * de acceso (PackagePhotos).
 *
 * Un paquete que quedó sin fotos al repartirse espera a que el comprador lo
 * resuelva (§3.3, 1.15b): con el selfie queda también con su persona, así
 * que puede tener dorsal y persona a la vez.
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
 * @property PackageResolution|null $resolution cómo se resolvió el paquete sin fotos (1.15b)
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $refund_amount lo que se le devuelve al comprador: lo pagado menos la comisión de la plataforma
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
     * Las fotos de un paquete por cara, copiadas antes de borrar sus caras
     * (1.11d): sin ellas el comprador las perdería.
     *
     * @return BelongsToMany<Photo, $this>
     */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(Photo::class, 'entitlement_photos')->withTimestamps();
    }

    /**
     * Paquetes que quedaron sin fotos al repartirse y nadie ha resuelto
     * todavía (§3.3, 1.15b): su parte de los fotógrafos sigue sin asignar.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingPhotos(Builder $query): void
    {
        $query->where('type', OrderItemType::Package)
            ->whereNull('resolution')
            ->whereHas('orderItem', fn (Builder $item) => $item->whereNotNull('settled_at')->whereDoesntHave('snapshots'));
    }

    public function isAwaitingPhotos(): bool
    {
        return $this->type === OrderItemType::Package
            && $this->resolution === null
            && $this->orderItem->settled_at !== null
            && ! $this->orderItem->snapshots()->exists();
    }

    /**
     * Si es un paquete que quedó sin fotos, resuelto o no: el que tiene la
     * página del paquete sin fotos (1.15b).
     */
    public function wasEmptyPackage(): bool
    {
        return $this->resolution !== null || $this->isAwaitingPhotos();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderItemType::class,
            'resolution' => PackageResolution::class,
            'resolved_at' => 'datetime',
            'refund_amount' => 'integer',
        ];
    }
}
