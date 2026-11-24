<?php

namespace App\Models;

use App\Enums\LinkIcon;
use Carbon\CarbonImmutable;
use Database\Factories\LinkPageLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un enlace propio de la página de enlaces (docs/ESPECIFICACION.md §8,
 * tarea 1.31), que gestiona el superadmin. Las redes sociales son enlaces
 * como los demás.
 *
 * @property int $id
 * @property string $title
 * @property string $url solo https://
 * @property LinkIcon $icon
 * @property int $position
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['title', 'url', 'icon', 'is_active'])]
class LinkPageLink extends Model
{
    /** @use HasFactory<LinkPageLinkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'icon' => LinkIcon::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
