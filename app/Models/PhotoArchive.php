<?php

namespace App\Models;

use App\Enums\PhotoArchiveStatus;
use App\Support\Media;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El ZIP con todas las fotos que una cuenta compró en un evento
 * (docs/ESPECIFICACION.md §4.3, tarea 2.11). Lo arma BuildPhotoArchiveJob;
 * vive en Spaces `archive_hours` y después se borra (model:prune).
 *
 * @property int $id
 * @property int $user_id
 * @property int $event_id
 * @property PhotoArchiveStatus $status
 * @property list<int> $photo_ids
 * @property string $photo_ids_hash
 * @property string|null $path
 * @property int|null $size_bytes
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Event $event
 */
class PhotoArchive extends Model
{
    use Prunable;

    /** Un ZIP que lleva más que esto sin armarse se da por perdido (el job tiene 30 minutos). */
    public const PENDING_MINUTES = 60;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * La huella de un conjunto de fotos, para encontrar el ZIP que ya las tiene.
     *
     * @param  list<int>  $photoIds  ordenados
     */
    public static function hashOf(array $photoIds): string
    {
        return hash('sha256', implode(',', $photoIds));
    }

    /**
     * Listo y todavía en Spaces.
     */
    public function isAvailable(): bool
    {
        return $this->status === PhotoArchiveStatus::Ready
            && $this->path !== null
            && $this->expires_at?->isFuture() === true;
    }

    /**
     * Todavía armándose, sin pasar del tiempo que puede tardar.
     */
    public function isPending(): bool
    {
        return $this->status === PhotoArchiveStatus::Pending
            && $this->created_at?->gt(now()->subMinutes(self::PENDING_MINUTES)) === true;
    }

    /**
     * Los vencidos, y los que no se armaron desde hace un día.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query) => $query
            ->where('expires_at', '<', now())
            ->orWhere(fn (Builder $stale) => $stale
                ->where('status', '!=', PhotoArchiveStatus::Ready)
                ->where('created_at', '<', now()->subDay())));
    }

    protected function pruning(): void
    {
        if ($this->path !== null) {
            Media::disk()->delete($this->path);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhotoArchiveStatus::class,
            'photo_ids' => 'array',
            'size_bytes' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
