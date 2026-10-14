<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La primera descarga de una foto con una orden que la cubre
 * (docs/ESPECIFICACION.md §9, tarea 1.19c): con una, la orden ya no se puede
 * deshacer (retracto). Una foto que cubren dos órdenes del comprador (suelta
 * y en un paquete) queda descargada en las dos.
 *
 * @property int $id
 * @property int $order_id
 * @property int $photo_id
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 * @property-read Photo $photo
 */
#[Fillable(['order_id', 'photo_id'])]
class PhotoDownload extends Model
{
    public const null UPDATED_AT = null;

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
}
