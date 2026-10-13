<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PhotographerProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $display_name
 * @property string|null $bio
 * @property string|null $instagram
 * @property string $city
 * @property CarbonImmutable|null $submitted_at cuándo envió la postulación a revisión (§2.2)
 * @property string|null $rejection_reason el motivo del último rechazo, mientras no la envíe de nuevo
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['display_name', 'bio', 'instagram', 'city'])]
class PhotographerProfile extends Model
{
    /** @use HasFactory<PhotographerProfileFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Enviada a revisión y sin verificar: está en la cola del admin.
     */
    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null && ! $this->isVerified();
    }

    public function isRejected(): bool
    {
        return $this->rejection_reason !== null && $this->submitted_at === null && ! $this->isVerified();
    }

    /**
     * Cómo va la postulación (1.3b): sin enviar (o sin perfil), en revisión,
     * rechazada o verificada.
     *
     * @return 'draft'|'submitted'|'rejected'|'verified'
     */
    public static function applicationStatus(?self $profile): string
    {
        return match (true) {
            $profile === null => 'draft',
            $profile->isVerified() => 'verified',
            $profile->isSubmitted() => 'submitted',
            $profile->isRejected() => 'rejected',
            default => 'draft',
        };
    }

    /**
     * Si ya tiene lo que el admin revisa: el perfil, su documento y su
     * cuenta de pago.
     */
    public function isReady(): bool
    {
        return $this->user->hasIdentityDocument() && $this->user->payoutAccount !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }
}
