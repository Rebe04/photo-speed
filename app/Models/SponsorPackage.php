<?php

namespace App\Models;

use App\Enums\ManualPaymentMethod;
use Carbon\CarbonImmutable;
use Database\Factories\SponsorPackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un paquete prepagado de fotos de un evento patrocinado
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28): el organizador le pagó a la
 * plataforma fuera de la pasarela y el superadmin lo registra. La suma de
 * sus fotos es el cupo del evento; las que no se usan se pierden.
 *
 * @property int $id
 * @property int $event_id
 * @property int $photos
 * @property int $amount COP
 * @property ManualPaymentMethod $method
 * @property string|null $reference
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 * @property-read User $creator
 */
#[Fillable(['photos', 'amount', 'method', 'reference'])]
class SponsorPackage extends Model
{
    /** @use HasFactory<SponsorPackageFactory> */
    use HasFactory;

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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photos' => 'integer',
            'amount' => 'integer',
            'method' => ManualPaymentMethod::class,
        ];
    }
}
