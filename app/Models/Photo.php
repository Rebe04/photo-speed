<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Foto de un evento (docs/ESPECIFICACION.md §5 y §7). La crea
 * ConfirmPhotoUpload; el original es privado y solo se entrega a quien la
 * compró.
 *
 * @property int $id
 * @property int $event_id
 * @property int $photographer_id
 * @property string $original_path
 * @property string $original_name
 * @property int $size_bytes
 * @property string|null $ocr_path
 * @property string|null $preview_path
 * @property string|null $thumb_path
 * @property int|null $width
 * @property int|null $height
 * @property CarbonImmutable|null $taken_at
 * @property string|null $phash
 * @property array{aperture: string|null, shutter: string|null, iso: int|null, focalLength: string|null, camera: string|null, lens: string|null, takenAt: string|null, subsec: string|null}|null $exif
 * @property PhotoStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read User $photographer
 * @property-read Collection<int, BibDetection> $bibDetections
 */
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'uploaded',
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function photographer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'photographer_id');
    }

    /**
     * @return HasMany<BibDetection, $this>
     */
    public function bibDetections(): HasMany
    {
        return $this->hasMany(BibDetection::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhotoStatus::class,
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'taken_at' => 'datetime',
            'exif' => 'array',
        ];
    }
}
