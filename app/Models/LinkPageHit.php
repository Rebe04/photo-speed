<?php

namespace App\Models;

use App\Enums\LinkPageHitKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un escaneo, una visita o un clic de la página de enlaces (1.31). Sin IP
 * ni nada de la persona.
 *
 * @property int $id
 * @property LinkPageHitKind $kind
 * @property int|null $link_page_link_id
 * @property int|null $event_id
 * @property string|null $label copia del título del enlace o del nombre del evento
 * @property CarbonImmutable $created_at
 */
#[Fillable(['kind', 'link_page_link_id', 'event_id', 'label'])]
class LinkPageHit extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LinkPageHitKind::class,
        ];
    }
}
