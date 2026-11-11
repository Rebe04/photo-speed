<?php

namespace App\Models;

use App\Enums\CoverStatus;
use App\Enums\HomeSection;
use Database\Factories\HomeImageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Foto del inicio del gestor de contenidos (1.24). El original queda privado
 * en el disco de medios; las versiones WebP públicas salen ya recortadas
 * (ProcessHomeImage).
 *
 * @property int $id
 * @property HomeSection $section
 * @property int $position
 * @property CoverStatus $status
 * @property string $original_path
 * @property int|null $original_width
 * @property int|null $original_height
 * @property list<float>|null $crop
 * @property string|null $processing_token
 * @property string|null $path
 * @property int|null $width
 * @property int|null $height
 * @property string|null $alt
 * @property string|null $credit_author
 * @property string|null $sport
 * @property string|null $caption
 * @property string|null $exposure
 * @property string|null $bib
 * @property list<float>|null $bib_box
 */
class HomeImage extends Model
{
    /** @use HasFactory<HomeImageFactory> */
    use HasFactory;

    protected $fillable = ['alt', 'credit_author', 'sport', 'caption', 'exposure', 'bib', 'bib_box'];

    protected function casts(): array
    {
        return [
            'section' => HomeSection::class,
            'status' => CoverStatus::class,
            'crop' => 'array',
            'bib_box' => 'array',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInSection(Builder $query, HomeSection $section): void
    {
        $query->where('section', $section)->orderBy('position')->orderBy('id');
    }

    /**
     * Tiene versiones públicas y los datos que exige el crédito (docs/BRAND.md
     * §8): sin ellos no se muestra en el inicio. El dorsal de «Así de rápido»
     * es opcional: sin él, la foto se encontró con un selfie.
     */
    public function isPublishable(): bool
    {
        return $this->path !== null && $this->width !== null && $this->height !== null
            && filled($this->alt) && filled($this->credit_author);
    }
}
