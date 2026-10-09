<?php

namespace App\Models;

use App\Enums\FaceConsentPurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de cada selfie que se sube (docs/ESPECIFICACION.md §6): los
 * términos dicen que subirlo es aceptar su uso, con cuenta o sin ella. El
 * selfie no se guarda; esto es lo único que queda.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email el que dio quien no tiene cuenta, si lo dio
 * @property int|null $event_id vacío en el borrado: busca en todos los eventos
 * @property FaceConsentPurpose $purpose
 * @property string $consent_version la de los términos que estaban vigentes
 * @property string $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $consented_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read Event|null $event
 */
class FaceConsent extends Model
{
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => FaceConsentPurpose::class,
            'consented_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
