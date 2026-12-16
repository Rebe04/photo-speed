<?php

namespace App\Models;

use App\Enums\DownloadSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una descarga de una foto comprada con una orden que la cubre: cuándo,
 * cómo y desde qué dispositivo, en categorías (DownloadDevice), sin IP ni el
 * User-Agent completo. Las guardan DownloadPhoto y DownloadPhotoArchive; el
 * admin las ve en la orden (GetAdminOrder). La primera, para el retracto,
 * sigue en PhotoDownload.
 *
 * @property int $id
 * @property int $order_id
 * @property int $photo_id
 * @property DownloadSource $source
 * @property string|null $device
 * @property string|null $os
 * @property string|null $browser
 * @property string|null $app
 * @property CarbonImmutable $created_at
 * @property-read Order $order
 * @property-read Photo $photo
 */
#[Fillable(['order_id', 'photo_id', 'source', 'device', 'os', 'browser', 'app'])]
class PhotoDownloadEvent extends Model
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

    protected function casts(): array
    {
        return [
            'source' => DownloadSource::class,
        ];
    }
}
