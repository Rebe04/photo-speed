<?php

namespace App\Models;

use App\Enums\OrderItemType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 * @property-read Photo|null $photo
 * @property-read FacePerson|null $facePerson
 */
#[Fillable(['type', 'photo_id', 'bib_number', 'face_person_id', 'price'])]
class OrderItem extends Model
{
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderItemType::class,
            'price' => 'integer',
        ];
    }
}
