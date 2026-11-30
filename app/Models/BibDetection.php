<?php

namespace App\Models;

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BibDetectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dorsal leído o asignado en una foto (docs/ESPECIFICACION.md §5 y §7).
 *
 * @property int $id
 * @property int $photo_id
 * @property int|null $face_detection_id la cara que tiene encima (1.11b)
 * @property string $bib_number
 * @property string|null $detected_text lo que leyó el OCR, con sus ceros («006»); null a mano, por cara o de antes de la 1.34
 * @property int|null $confidence puntos básicos (9734 = 97,34 %)
 * @property array{left: float, top: float, width: float, height: float}|null $bbox proporciones de la imagen
 * @property BibDetectionSource $source
 * @property BibDetectionStatus $status
 * @property int|null $reviewed_by quien lo confirmó, rechazó o puso a mano (1.11)
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $face_erased_at cuándo el titular borró la cara que lo decidió (1.11d): la identificación por cara ya no lo toca
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Photo $photo
 * @property-read FaceDetection|null $faceDetection
 * @property-read User|null $reviewer
 */
class BibDetection extends Model
{
    /** @use HasFactory<BibDetectionFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }

    /**
     * @return BelongsTo<FaceDetection, $this>
     */
    public function faceDetection(): BelongsTo
    {
        return $this->belongsTo(FaceDetection::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confidence' => 'integer',
            'bbox' => 'array',
            'source' => BibDetectionSource::class,
            'status' => BibDetectionStatus::class,
            'reviewed_at' => 'datetime',
            'face_erased_at' => 'datetime',
        ];
    }
}
