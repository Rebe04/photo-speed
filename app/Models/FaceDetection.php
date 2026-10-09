<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FaceDetectionFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una cara de una foto, registrada en la colección de Rekognition del evento
 * (docs/ESPECIFICACION.md §5.1, tarea 1.11b). El vector lo guarda
 * Rekognition; aquí solo su FaceId, el recuadro y la nitidez.
 *
 * @property int $id
 * @property int $photo_id
 * @property int|null $face_person_id vacía mientras una cara borrosa no se parezca a una nítida
 * @property string $rekognition_face_id
 * @property array{left: float, top: float, width: float, height: float} $bbox proporciones de la versión para OCR
 * @property int $sharpness nitidez de Rekognition en puntos básicos (0 a 10000)
 * @property int $width_px ancho en píxeles de la versión para OCR
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Photo $photo
 * @property-read FacePerson|null $person
 * @property-read Collection<int, BibDetection> $bibDetections
 */
class FaceDetection extends Model
{
    /** @use HasFactory<FaceDetectionFactory> */
    use HasFactory;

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
    public function person(): BelongsTo
    {
        return $this->belongsTo(FacePerson::class, 'face_person_id');
    }

    /**
     * Los dorsales leídos debajo de esta cara.
     *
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
            'bbox' => 'array',
            'sharpness' => 'integer',
            'width_px' => 'integer',
        ];
    }
}
