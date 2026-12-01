<?php

namespace App\Models;

use App\Enums\BibDetectionStatus;
use App\Enums\PhotoStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $uploaded_by el superadmin que la subió a nombre del fotógrafo (1.38)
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
 * @property CarbonImmutable|null $hidden_at oculta por un reclamo (1.19b)
 * @property int|null $hidden_by
 * @property string|null $hidden_reason
 * @property CarbonImmutable|null $bibs_reviewed_at revisada sin dorsal visible (1.11)
 * @property int|null $bibs_reviewed_by
 * @property CarbonImmutable|null $faces_indexed_at ya pasó por IndexFacesJob (1.11b)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read User $photographer
 * @property-read User|null $hider
 * @property-read Collection<int, BibDetection> $bibDetections
 * @property-read Collection<int, FaceDetection> $faceDetections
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
     * El superadmin que la subió a nombre del fotógrafo (1.38).
     *
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * El admin que la ocultó (1.19b).
     *
     * @return BelongsTo<User, $this>
     */
    public function hider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    /**
     * @return HasMany<BibDetection, $this>
     */
    public function bibDetections(): HasMany
    {
        return $this->hasMany(BibDetection::class);
    }

    /**
     * @return HasMany<FaceDetection, $this>
     */
    public function faceDetections(): HasMany
    {
        return $this->hasMany(FaceDetection::class);
    }

    /**
     * Fotos no identificadas (§4.3): listas, sin ningún dorsal confirmado.
     * Se ven y se venden sueltas en su apartado de la página del evento.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnidentified(Builder $query): void
    {
        $query->where('status', PhotoStatus::Ready)
            ->whereDoesntHave('bibDetections', fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Confirmed));
    }

    /**
     * Fotos que esperan la identificación de dorsales (1.11): las que tienen
     * una lectura sugerida por resolver, aunque ya tengan otro dorsal
     * confirmado (dos amigos abrazados: el OCR leyó bien a uno y dudó con
     * el otro), y las no identificadas sin marcar como revisadas sin dorsal
     * visible.
     *
     * @param  Builder<self>  $query
     */
    public function scopePendingBibReview(Builder $query): void
    {
        $query->where('status', PhotoStatus::Ready)->where(fn (Builder $pending) => $pending
            ->whereHas('bibDetections', fn (Builder $detections) => $detections->where('status', BibDetectionStatus::Suggested))
            ->orWhere(fn (Builder $unidentified) => $unidentified->unidentified()->whereNull('bibs_reviewed_at')));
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
            'bibs_reviewed_at' => 'datetime',
            'faces_indexed_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }
}
