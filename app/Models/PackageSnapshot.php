<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una foto con la que se repartió un paquete entre sus fotógrafos
 * (docs/ESPECIFICACION.md §3.3, tarea 1.15). Queda como estaba al cerrar la
 * subida: las fotos que se sumen después siguen en el paquete, pero no
 * cambian el reparto.
 *
 * @property int $id
 * @property int $order_item_id
 * @property int $photo_id
 * @property int $photographer_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read OrderItem $orderItem
 * @property-read Photo $photo
 */
#[Fillable(['photo_id', 'photographer_id'])]
class PackageSnapshot extends Model
{
    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }
}
